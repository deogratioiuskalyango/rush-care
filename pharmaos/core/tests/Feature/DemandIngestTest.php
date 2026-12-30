<?php

namespace Tests\Feature;

use App\Models\DemandSource;
use App\Models\Document;
use App\Models\ForecastRun;
use App\Models\Organisation;
use App\Models\Product;
use App\Models\ProductMapping;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\DatabaseTestCase;

class DemandIngestTest extends DatabaseTestCase
{
    private Organisation $org;

    private User $planner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = $this->makeOrg();
        $this->planner = $this->makeMember($this->org, ['planner']);
    }

    private function as(User $u): static
    {
        return $this->actingInOrg($u, $this->org);
    }

    private function consentDoc(): string
    {
        return Document::on('pgsql_owner')->create(['org_id' => $this->org->id, 'number' => 'DSA-'.Str::random(4),
            'title' => 'Data-sharing agreement', 'type' => 'policy', 'owner_id' => $this->planner->id])->id;
    }

    /** @return array{0: string, 1: string} source id, key */
    private function source(array $attrs = []): array
    {
        $id = $this->as($this->planner)->postJson('/api/v1/demand-sources', array_merge([
            'name' => 'Test shop 1', 'kind' => 'rushcare_shop', 'region' => 'Kampala', 'consent_document_id' => $this->consentDoc(),
        ], $attrs))->assertCreated()->json('data.id');
        $key = $this->as($this->planner)->postJson("/api/v1/demand-sources/{$id}/key")->assertCreated()->json('key');

        return [$id, $key];
    }

    private function fixture(): array
    {
        return json_decode(file_get_contents(base_path('tests/fixtures/rushcare-bridge/observations.json')), true);
    }

    private function send(string $key, array $body)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($key)->postJson('/api/v1/demand/observations', $body);
    }

    public function test_rushcare_bridge_contract_fixture_is_accepted_once(): void
    {
        [, $key] = $this->source();
        $this->send($key, $this->fixture())->assertOk()->assertJsonPath('summary', ['accepted' => 8]);
        $this->send($key, $this->fixture())->assertOk()->assertJsonPath('summary', ['duplicate' => 8]);
    }

    public function test_same_period_under_a_new_id_is_not_double_counted(): void
    {
        [, $key] = $this->source();
        $body = $this->fixture();
        $this->send($key, $body);
        $body['observations'][0]['id'] = (string) Str::uuid7();
        $this->send($key, ['observations' => [$body['observations'][0]]])->assertJsonPath('results.0.status', 'duplicate_period');
    }

    public function test_bad_rows_are_rejected_with_reasons_and_good_rows_still_land(): void
    {
        [, $key] = $this->source();
        $rows = array_slice($this->fixture()['observations'], 0, 2);
        $rows[1]['qty_sold'] = -5;
        $res = $this->send($key, ['observations' => $rows])->assertOk();
        $res->assertJsonPath('results.0.status', 'accepted')->assertJsonPath('results.1.status', 'rejected');
        $this->assertContains('qty_sold must be a whole number, zero or more', $res->json('results.1.problems'));
    }

    public function test_keys_are_checked_and_rotating_revokes_the_old_one(): void
    {
        [$id, $key] = $this->source();
        $this->send('nonsense', $this->fixture())->assertUnauthorized();
        $this->send($key.'x', $this->fixture())->assertUnauthorized();
        $new = $this->as($this->planner)->postJson("/api/v1/demand-sources/{$id}/key")->json('key');
        $this->send($key, $this->fixture())->assertUnauthorized();
        $this->send($new, $this->fixture())->assertOk();
        $this->assertSame(hash('sha256', Str::after($new, '.')), DemandSource::on('pgsql_owner')->find($id)->getAttributes()['key_hash'], 'only the hash is stored');
    }

    public function test_no_consent_no_data(): void
    {
        [$id, $key] = $this->source(['consent_document_id' => null]);
        $this->send($key, $this->fixture())->assertForbidden()->assertJsonPath('error', 'consent_missing');

        [$id2, $key2] = $this->source(['consent_expires_on' => now()->subDay()->toDateString()]);
        $this->send($key2, $this->fixture())->assertForbidden()->assertJsonPath('error', 'consent_missing');
    }

    public function test_suspended_sources_are_refused(): void
    {
        [$id, $key] = $this->source();
        $this->as($this->planner)->patchJson("/api/v1/demand-sources/{$id}", ['status' => 'suspended'])->assertOk();
        $this->send($key, $this->fixture())->assertForbidden();
    }

    public function test_mapping_turns_outlet_codes_into_a_weekly_series(): void
    {
        [, $key] = $this->source();
        $this->send($key, $this->fixture());
        $this->as($this->planner)->getJson('/api/v1/demand/unmapped')->assertOk()->assertJsonCount(2, 'data');

        $product = Product::on('pgsql_owner')->create(['org_id' => $this->org->id, 'code' => 'TP-1', 'generic_name' => 'Test product A',
            'dosage_form' => 'tablet', 'strength_text' => 'TEST', 'route' => 'oral']);
        $this->as($this->planner)->postJson('/api/v1/product-mappings', ['external_code' => 'RC-TEST-0001', 'product_id' => $product->id])->assertCreated();
        $this->as($this->planner)->getJson('/api/v1/demand/unmapped')->assertJsonCount(1, 'data');

        $series = $this->as($this->planner)->getJson("/api/v1/demand/series?product_id={$product->id}&from=2026-10-26&to=2026-11-29")->assertOk()->json('data');
        $this->assertSame([0, 400, 410, 420, 430], array_column($series, 'qty_sold'));
        $this->assertSame('2026-10-26', $series[0]['week_start']);
        $this->as($this->planner)->getJson("/api/v1/demand/series?product_id={$product->id}&from=2026-10-26&to=2026-11-29&region=Gulu")
            ->assertJsonPath('data.1.qty_sold', 0);
    }

    public function test_forecast_is_stored_with_its_input_method_and_accuracy(): void
    {
        config(['services.pharmaos_ai.url' => 'http://ai.test', 'services.pharmaos_ai.token' => 'test-token']);
        Http::fake(['ai.test/v1/forecast' => Http::response(['model_version' => 'baselines-0.1.0', 'results' => [[
            'key' => 'x', 'status' => 'ok', 'method' => 'moving_average_4', 'wape' => 0.18, 'p50' => [410, 410], 'p10' => null, 'p90' => null,
            'assumptions' => ['a'], 'limitations' => [],
        ]]])]);
        $product = Product::on('pgsql_owner')->create(['org_id' => $this->org->id, 'code' => 'TP-1', 'generic_name' => 'G',
            'dosage_form' => 'tablet', 'strength_text' => 'TEST', 'route' => 'oral']);

        $run = $this->as($this->planner)->postJson('/api/v1/forecasts', ['product_id' => $product->id, 'from' => '2026-09-07', 'to' => '2026-11-29', 'horizon_weeks' => 2])
            ->assertCreated()->json('data');
        $this->assertSame('moving_average_4', $run['method']);
        $this->assertEquals(0.18, $run['wape']);
        $this->assertSame([], $run['input']); // no sales recorded for this product: every week is a leading empty week
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer test-token') && $r['horizon'] === 2);
        $this->assertSame(1, ForecastRun::on('pgsql_owner')->count());
    }

    public function test_forecast_series_starts_at_first_sale_and_ends_at_last_complete_week(): void
    {
        config(['services.pharmaos_ai.url' => 'http://ai.test', 'services.pharmaos_ai.token' => 'test-token']);
        Http::fake(['ai.test/v1/forecast' => Http::response(['model_version' => 'm', 'results' => [[
            'key' => 'x', 'status' => 'insufficient_data', 'method' => null, 'p50' => null, 'p10' => null, 'p90' => null, 'assumptions' => [], 'limitations' => [],
        ]]])]);
        $product = Product::on('pgsql_owner')->create(['org_id' => $this->org->id, 'code' => 'TP-2', 'generic_name' => 'G',
            'dosage_form' => 'tablet', 'strength_text' => 'TEST', 'route' => 'oral']);
        [$sourceId] = $this->source();
        ProductMapping::on('pgsql_owner')->create(['org_id' => $this->org->id, 'source_id' => $sourceId, 'external_code' => 'SKU-9', 'product_id' => $product->id, 'confirmed_by' => $this->planner->id]);
        $thisWeek = now('Africa/Kampala')->startOfWeek()->toImmutable();
        foreach ([3 => 5, 0 => 99] as $weeksAgo => $qty) { // a sale 3 weeks ago, and a partial one this week
            $start = $thisWeek->subWeeks($weeksAgo);
            DB::connection('pgsql_owner')->table('demand_observations')->insert(['id' => (string) Str::uuid7(), 'org_id' => $this->org->id,
                'source_id' => $sourceId, 'external_code' => 'SKU-9', 'period_start' => $start->toDateString(),
                'period_end' => $start->addDays(6)->toDateString(), 'qty_sold' => $qty, 'uom' => 'tablet', 'received_at' => now()]);
        }

        $input = $this->as($this->planner)->postJson('/api/v1/forecasts', ['product_id' => $product->id,
            'from' => $thisWeek->subWeeks(10)->toDateString(), 'to' => now('Africa/Kampala')->toDateString(), 'horizon_weeks' => 2])
            ->assertCreated()->json('data.input');

        $this->assertSame([5, 0, 0], array_column($input, 'qty_sold')); // starts at the first sale, leaves out this week's 99
        $this->assertSame($thisWeek->subWeek()->toDateString(), end($input)['week_start']);
    }

    public function test_forecast_reports_when_ai_is_not_configured(): void
    {
        config(['services.pharmaos_ai.url' => null]);
        $product = Product::on('pgsql_owner')->create(['org_id' => $this->org->id, 'code' => 'TP-1', 'generic_name' => 'G',
            'dosage_form' => 'tablet', 'strength_text' => 'TEST', 'route' => 'oral']);
        $this->as($this->planner)->postJson('/api/v1/forecasts', ['product_id' => $product->id, 'from' => '2026-09-07', 'to' => '2026-11-29', 'horizon_weeks' => 2])
            ->assertStatus(503)->assertJsonPath('error', 'ai_unavailable');
    }

    public function test_only_planners_manage_sources(): void
    {
        $this->as($this->makeMember($this->org, ['warehouse_operator']))
            ->postJson('/api/v1/demand-sources', ['name' => 'X', 'kind' => 'rushcare_shop', 'region' => 'K'])->assertForbidden();
    }

    public function test_demand_tables_are_tenant_isolated_and_observations_append_only(): void
    {
        $src = fn ($org) => DemandSource::on('pgsql_owner')->create(['org_id' => $org->id, 'name' => 'S', 'kind' => 'wholesaler', 'region' => 'K'])->id;
        $this->assertTenantIsolated('demand_sources', fn () => ['name' => 'S', 'kind' => 'wholesaler', 'region' => 'K']);
        $this->assertTenantIsolated('demand_observations', fn ($org) => ['source_id' => $src($org), 'external_code' => 'C'.uniqid(),
            'period_start' => '2026-11-02', 'period_end' => '2026-11-08', 'qty_sold' => 1, 'uom' => 'tablet', 'received_at' => now()], appendOnly: true);
    }
}
