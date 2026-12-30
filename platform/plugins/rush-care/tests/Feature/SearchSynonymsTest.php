<?php

namespace Botble\RushCare\Tests\Feature;

use Botble\RushCare\Database\Seeders\SearchSynonymSeeder;
use Botble\RushCare\Models\SearchSynonym;
use Botble\RushCare\Models\Shop;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;

/** Brand → generic names on website search; only pharmacist-checked pairs are used. */
class SearchSynonymsTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        SearchSynonym::query()->delete();
    }

    public function test_an_unchecked_pair_is_ignored(): void
    {
        app(SearchSynonymSeeder::class)->run();
        $this->assertSame(0, SearchSynonym::query()->whereNotNull('reviewed_at')->count());

        $this->get(route('public.products', ['q' => 'Panadol']))->assertOk()->assertDontSee('you searched Panadol');
    }

    public function test_a_checked_pair_searches_the_generic_and_says_so(): void
    {
        SearchSynonym::query()->create(['term' => 'panadol', 'generic' => 'paracetamol', 'reviewed_at' => now()]);

        $this->get(route('public.products', ['q' => ' Panadol ']))->assertOk()
            ->assertSee('Showing results for paracetamol (you searched Panadol)');
        $this->get(route('public.products', ['q' => 'Panadol Extra']))->assertOk()->assertDontSee('you searched');
    }

    public function test_pharmacist_adds_and_checks_a_pair_in_the_admin(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $admin = $this->makeMember($this->makeShop(Shop::DRUG_SHOP, 'Admin home'), 'owner');
        $admin->forceFill(['super_user' => 1])->save();

        $this->actingAs($admin)->post(route('rush-care.synonyms.store'), ['term' => ' Brufen ', 'generic' => 'ibuprofen'])->assertSessionHasNoErrors();
        $pair = SearchSynonym::query()->sole();
        $this->assertSame('brufen', $pair->term);
        $this->assertNull($pair->reviewed_at);
        $this->actingAs($admin)->post(route('rush-care.synonyms.store'), ['term' => 'BRUFEN', 'generic' => 'x'])->assertSessionHasErrors('term');

        $this->actingAs($admin)->post(route('rush-care.synonyms.review', $pair))->assertRedirect();
        $this->assertNotNull($pair->refresh()->reviewed_at);
        $this->assertSame((int) $admin->id, $pair->reviewed_by);
        $this->actingAs($admin)->get(route('rush-care.synonyms.index'))->assertOk()->assertSee('brufen')->assertSee('Checked');
    }
}
