<?php

namespace Tests\Feature;

use App\Models\Organisation;
use App\Models\Product;
use App\Models\User;
use Tests\DatabaseTestCase;

/** Test data uses obviously fake names: no clinical facts in fixtures. */
class ProductMasterTest extends DatabaseTestCase
{
    private Organisation $org;

    private User $qa;

    private User $pharmacist;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = $this->makeOrg();
        $this->qa = $this->makeMember($this->org, ['qa_officer']);
        $this->pharmacist = $this->makeMember($this->org, ['responsible_pharmacist']);
    }

    private function as(User $u): static
    {
        return $this->actingInOrg($u, $this->org);
    }

    private function substance(string $name = 'Test substance A'): string
    {
        return $this->as($this->qa)->postJson('/api/v1/substances', ['inn_name' => $name, 'role' => 'API'])
            ->assertCreated()->assertJsonPath('data.clinical_review_status', 'needs_pharmacist_review')->json('data.id');
    }

    private function product(string $substanceId, array $extra = []): array
    {
        return $this->as($this->qa)->postJson('/api/v1/products', array_merge([
            'code' => 'TP-001', 'generic_name' => 'Test product A', 'dosage_form' => 'tablet', 'strength_text' => 'TEST 10 mg',
            'route' => 'oral', 'components' => [['substance_id' => $substanceId, 'quantity' => '10.000000', 'uom' => 'mg']],
        ], $extra))->assertCreated()->json('data');
    }

    private function review(string $path)
    {
        return $this->as($this->pharmacist)->postJson($path, ['password' => 'secret-password', 'comment' => 'Checked against reference']);
    }

    public function test_new_products_need_pharmacist_review_and_substances_go_first(): void
    {
        $sub = $this->substance();
        $p = $this->product($sub);
        $this->assertSame('needs_pharmacist_review', $p['clinical_review_status']);
        $this->assertSame('10.000000', $p['components'][0]['quantity']);

        $this->review("/api/v1/products/{$p['id']}/review")->assertStatus(422)->assertJsonFragment(['error' => 'rule']);
        $this->review("/api/v1/substances/{$sub}/review")->assertOk()->assertJsonPath('data.clinical_review_status', 'reviewed');
        $this->review("/api/v1/products/{$p['id']}/review")->assertOk()->assertJsonPath('data.clinical_review_status', 'reviewed');
    }

    public function test_only_the_pharmacist_can_review(): void
    {
        $sub = $this->substance();
        $this->as($this->qa)->postJson("/api/v1/substances/{$sub}/review", ['password' => 'secret-password'])->assertForbidden();
    }

    public function test_clinical_change_resets_review_but_brand_change_does_not(): void
    {
        $sub = $this->substance();
        $p = $this->product($sub);
        $this->review("/api/v1/substances/{$sub}/review");
        $this->review("/api/v1/products/{$p['id']}/review");

        $this->as($this->qa)->patchJson("/api/v1/products/{$p['id']}", ['brand_name' => 'Brand X', 'reason' => 'Brand agreed'])
            ->assertOk()->assertJsonPath('data.clinical_review_status', 'reviewed');
        $this->as($this->qa)->patchJson("/api/v1/products/{$p['id']}", ['strength_text' => 'TEST 20 mg', 'reason' => 'New strength'])
            ->assertOk()->assertJsonPath('data.clinical_review_status', 'needs_pharmacist_review');
    }

    public function test_changing_components_resets_review_and_updates_need_a_reason(): void
    {
        $sub = $this->substance();
        $p = $this->product($sub);
        $this->review("/api/v1/substances/{$sub}/review");
        $this->review("/api/v1/products/{$p['id']}/review");
        $this->as($this->qa)->patchJson("/api/v1/products/{$p['id']}", ['brand_name' => 'X'])->assertStatus(422);
        $this->as($this->qa)->patchJson("/api/v1/products/{$p['id']}", [
            'components' => [['substance_id' => $sub, 'quantity' => '12.5', 'uom' => 'mg']], 'reason' => 'Reformulated',
        ])->assertOk()->assertJsonPath('data.clinical_review_status', 'needs_pharmacist_review');
    }

    public function test_quantities_are_exact_decimals_and_units_are_checked(): void
    {
        $sub = $this->substance();
        $this->as($this->qa)->postJson('/api/v1/products', ['code' => 'TP-9', 'generic_name' => 'X', 'dosage_form' => 'tablet',
            'strength_text' => 'x', 'route' => 'oral', 'components' => [['substance_id' => $sub, 'quantity' => '1e3', 'uom' => 'mg']]])->assertStatus(422);
        $this->as($this->qa)->postJson('/api/v1/products', ['code' => 'TP-9', 'generic_name' => 'X', 'dosage_form' => 'tablet',
            'strength_text' => 'x', 'route' => 'oral', 'components' => [['substance_id' => $sub, 'quantity' => '1', 'uom' => 'spoons']]])->assertStatus(422);
    }

    public function test_packs_validate_barcodes(): void
    {
        $p = $this->product($this->substance());
        $this->as($this->qa)->postJson("/api/v1/products/{$p['id']}/packs", ['gtin' => '4006381333932', 'description' => 'Box', 'units_per_pack' => 100, 'base_unit' => 'tablet'])
            ->assertStatus(422)->assertJsonValidationErrors('gtin');
        $this->as($this->qa)->postJson("/api/v1/products/{$p['id']}/packs", ['gtin' => '4006381333931', 'description' => 'Box of 100', 'units_per_pack' => 100, 'base_unit' => 'tablet'])
            ->assertCreated();
    }

    public function test_sellable_only_with_granted_unexpired_registration(): void
    {
        $p = $this->product($this->substance());
        $reg = $this->makeMember($this->org, ['regulatory']);
        $this->as($reg)->getJson("/api/v1/products/{$p['id']}/sellable?country=UG")->assertOk()->assertJsonPath('sellable', false);

        $this->as($reg)->postJson("/api/v1/products/{$p['id']}/registrations", ['country' => 'UG', 'authority' => 'PPB'])->assertStatus(422);
        $r = $this->as($reg)->postJson("/api/v1/products/{$p['id']}/registrations", ['country' => 'UG', 'authority' => 'NDA', 'status' => 'submitted'])
            ->assertCreated()->json('data');
        $this->as($reg)->patchJson("/api/v1/registrations/{$r['id']}", ['status' => 'granted'])->assertStatus(422); // needs the number
        $this->as($reg)->patchJson("/api/v1/registrations/{$r['id']}", ['status' => 'granted', 'number' => 'TEST/REG/0001',
            'granted_on' => now()->subYear()->toDateString(), 'expires_on' => now()->addYears(4)->toDateString()])->assertOk();
        $this->as($reg)->getJson("/api/v1/products/{$p['id']}/sellable?country=UG")->assertJsonPath('sellable', true);
        $this->as($reg)->getJson("/api/v1/products/{$p['id']}/sellable?country=KE")->assertJsonPath('sellable', false);

        $this->as($reg)->patchJson("/api/v1/registrations/{$r['id']}", ['expires_on' => now()->subDay()->toDateString(), 'granted_on' => now()->subYears(5)->toDateString()])->assertOk();
        $this->as($reg)->getJson("/api/v1/products/{$p['id']}/sellable?country=UG")->assertJsonPath('sellable', false);
    }

    public function test_product_codes_are_unique_per_org_not_globally(): void
    {
        $this->product($this->substance());
        $other = $this->makeOrg();
        $otherQa = $this->makeMember($other, ['qa_officer']);
        $sub = $this->actingInOrg($otherQa, $other)->postJson('/api/v1/substances', ['inn_name' => 'Test substance A', 'role' => 'API'])->json('data.id');
        $this->actingInOrg($otherQa, $other)->postJson('/api/v1/products', ['code' => 'TP-001', 'generic_name' => 'Other', 'dosage_form' => 'tablet',
            'strength_text' => 'x', 'route' => 'oral', 'components' => [['substance_id' => $sub, 'quantity' => '1', 'uom' => 'mg']]])->assertCreated();
        $this->assertSame(1, Product::on('pgsql_owner')->where('org_id', $this->org->id)->count());
    }

    public function test_cannot_use_another_orgs_substance(): void
    {
        $other = $this->makeOrg();
        $foreign = $this->actingInOrg($this->makeMember($other, ['qa_officer']), $other)
            ->postJson('/api/v1/substances', ['inn_name' => 'Foreign', 'role' => 'API'])->json('data.id');
        $this->as($this->qa)->postJson('/api/v1/products', ['code' => 'TP-2', 'generic_name' => 'X', 'dosage_form' => 'tablet',
            'strength_text' => 'x', 'route' => 'oral', 'components' => [['substance_id' => $foreign, 'quantity' => '1', 'uom' => 'mg']]])
            ->assertStatus(422)->assertJsonValidationErrors('components.0.substance_id');
    }

    public function test_product_tables_are_tenant_isolated(): void
    {
        $this->assertTenantIsolated('substances', fn () => ['inn_name' => 'S'.uniqid(), 'role' => 'API']);
        $this->assertTenantIsolated('products', fn () => ['code' => 'P'.uniqid(), 'generic_name' => 'G', 'dosage_form' => 'tablet', 'strength_text' => 's', 'route' => 'oral']);
        $this->assertTenantIsolated('materials', fn () => ['code' => 'M'.uniqid(), 'name' => 'M', 'kind' => 'label', 'uom' => 'unit']);
        $mkProduct = fn ($org) => Product::on('pgsql_owner')->create(['org_id' => $org->id, 'code' => 'P'.uniqid(), 'generic_name' => 'G', 'dosage_form' => 'tablet', 'strength_text' => 's', 'route' => 'oral'])->id;
        $this->assertTenantIsolated('packs', fn ($org) => ['product_id' => $mkProduct($org), 'description' => 'd', 'units_per_pack' => 1, 'base_unit' => 'tablet']);
        $this->assertTenantIsolated('registrations', fn ($org) => ['product_id' => $mkProduct($org), 'country' => 'UG', 'authority' => 'NDA']);
    }
}
