<?php

namespace Tests\Feature;

use App\Models\DemandSource;
use App\Models\Document;
use App\Models\Product;
use App\Models\ProductMapping;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\DatabaseTestCase;

/**
 * Talks to a running pharmaos/ai service. Skipped unless PHARMAOS_AI_TEST_URL and PHARMAOS_AI_TEST_TOKEN are set:
 *   (cd ../ai && PHARMAOS_AI_TOKEN=t .venv/bin/uvicorn pharmaos_ai.app:app --port 8100)
 *   PHARMAOS_AI_TEST_URL=http://127.0.0.1:8100 PHARMAOS_AI_TEST_TOKEN=t php artisan test --filter=PharmaAiIntegration
 */
class PharmaAiIntegrationTest extends DatabaseTestCase
{
    public function test_core_and_ai_service_agree_on_the_contract(): void
    {
        $url = getenv('PHARMAOS_AI_TEST_URL');
        if (! $url) {
            $this->markTestSkipped('PharmaAI not running (set PHARMAOS_AI_TEST_URL).');
        }
        config(['services.pharmaos_ai.url' => $url, 'services.pharmaos_ai.token' => getenv('PHARMAOS_AI_TEST_TOKEN')]);

        $org = $this->makeOrg();
        $planner = $this->makeMember($org, ['planner']);
        $product = app(TenantContext::class)->run($org->id, function () use ($planner) {
            $doc = Document::create(['number' => 'DSA-1', 'title' => 'DSA', 'type' => 'policy', 'owner_id' => $planner->id]);
            $src = DemandSource::create(['name' => 'Demo shop', 'kind' => 'rushcare_shop', 'region' => 'Kampala', 'consent_document_id' => $doc->id, 'is_demo' => true]);
            $product = Product::create(['code' => 'DEMO-1', 'generic_name' => 'Demo product', 'dosage_form' => 'tablet', 'strength_text' => 'DEMO', 'route' => 'oral', 'is_demo' => true]);
            ProductMapping::create(['external_code' => 'DEMO-1', 'product_id' => $product->id, 'confirmed_by' => $planner->id]);
            $monday = now()->startOfWeek()->subWeeks(20);
            for ($w = 0; $w < 20; $w++) { // DEMO data: a steady pattern, labelled is_demo
                DB::table('demand_observations')->insert(['id' => (string) Str::uuid7(), 'org_id' => $src->org_id, 'source_id' => $src->id,
                    'external_code' => 'DEMO-1', 'period_start' => $monday->copy()->addWeeks($w)->toDateString(),
                    'period_end' => $monday->copy()->addWeeks($w)->addDays(6)->toDateString(), 'qty_sold' => 100 + ($w % 2) * 20,
                    'uom' => 'tablet', 'is_demo' => true, 'received_at' => now()]);
            }

            return $product;
        }, $planner->id);

        $run = $this->actingInOrg($planner, $org)->postJson('/api/v1/forecasts', [
            'product_id' => $product->id, 'from' => now()->startOfWeek()->subWeeks(20)->toDateString(),
            'to' => now()->subWeek()->endOfWeek()->toDateString(), 'horizon_weeks' => 4,
        ])->assertCreated()->json('data');

        $this->assertSame('ok', $run['status']);
        $this->assertCount(4, $run['result']['p50']);
        $this->assertNotNull($run['wape']);
        $this->assertNotEmpty($run['result']['backtest']);
    }
}
