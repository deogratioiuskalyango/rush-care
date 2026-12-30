<?php

namespace Botble\RushCare\Tests\Feature;

use Botble\ACL\Models\User;
use Botble\RushCare\Models\AuditLog;
use Botble\RushCare\Models\PackUnit;
use Botble\RushCare\Models\Product;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Models\ShopProduct;
use Botble\RushCare\Models\StockMovement;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/** Products and prices screen, opening-stock import, master-list review stamp. */
class CatalogAndImportTest extends FeatureTestCase
{
    private Shop $shop;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->shop = $this->makeShop();
        $this->owner = $this->makeMember($this->shop, 'owner');
    }

    private function master(string $class = 'C'): Product
    {
        $p = Product::query()->create(['name' => 'Cat item '.Str::random(6), 'drug_class' => $class, 'base_unit' => 'tablet']);
        PackUnit::query()->create(['product_id' => $p->id, 'name' => 'strip', 'base_units' => 10]);

        return $p;
    }

    /** @return Collection<int, ShopProduct> */
    private function items()
    {
        $this->context()->set($this->shop->id, 'owner');
        $items = ShopProduct::query()->with('product')->get();
        $this->context()->clear();

        return $items;
    }

    public function test_owner_adds_master_product_then_sets_pack_price_with_audit(): void
    {
        $p = $this->master();
        $this->actingAs($this->owner)->post(route('rush-care.counter.products.store'), ['kind' => 'master', 'product_id' => $p->id, 'price' => 150, 'reorder_level' => 20])
            ->assertRedirect();
        $item = $this->items()->firstOrFail();
        $this->assertSame([150, 20], [$item->price_per_base_unit_ugx, $item->reorder_level]);

        $this->post(route('rush-care.counter.product.update', $item->id), ['price' => 160, 'pack_prices' => ['strip' => 1500, 'box' => 999], 'reorder_level' => 30, 'active' => 1])
            ->assertRedirect(route('rush-care.counter.products'));
        $item->refresh();
        $this->assertSame(['strip' => 1500], $item->pack_prices, 'unknown pack "box" is dropped');
        $this->assertSame(160, $item->price_per_base_unit_ugx);

        $audit = AuditLog::query()->withoutGlobalScopes()->where('subject_id', $item->id)->where('action', 'price.change')->firstOrFail();
        $this->assertSame(150, $audit->after['before']['price_ugx']);
        $this->assertSame($this->shop->id, $audit->shop_id);
    }

    public function test_drug_shop_cannot_add_unclassified_or_class_b(): void
    {
        foreach (['UNCLASSIFIED', 'B1'] as $class) {
            $this->actingAs($this->owner)->post(route('rush-care.counter.products.store'), ['kind' => 'master', 'product_id' => $this->master($class)->id, 'price' => 100])
                ->assertSessionHasErrors('form');
        }
        $this->assertCount(0, $this->items());
    }

    public function test_shop_item_must_not_be_a_master_medicine(): void
    {
        $p = $this->master();
        $this->actingAs($this->owner)->post(route('rush-care.counter.products.store'), ['kind' => 'local', 'local_name' => $p->name, 'price' => 100, 'not_medicine' => 1])
            ->assertSessionHasErrors('form');
        $this->post(route('rush-care.counter.products.store'), ['kind' => 'local', 'local_name' => 'Bar soap 200 g', 'price' => 2500])
            ->assertSessionHasErrors('not_medicine');
        $this->post(route('rush-care.counter.products.store'), ['kind' => 'local', 'local_name' => 'Bar soap 200 g', 'price' => 2500, 'not_medicine' => 1])
            ->assertRedirect();
        $this->assertSame('NON_MEDICINE', $this->items()->firstOrFail()->drugClass());
    }

    public function test_attendant_cannot_see_or_change_prices(): void
    {
        $attendant = $this->makeMember($this->shop, 'attendant');
        $this->actingAs($attendant)->get(route('rush-care.counter.products'))->assertForbidden();
        $this->post(route('rush-care.counter.products.store'), ['kind' => 'local', 'local_name' => 'X item', 'price' => 1, 'not_medicine' => 1])->assertForbidden();
        $this->get(route('rush-care.counter.import'))->assertForbidden();
    }

    public function test_import_previews_then_saves_good_rows_only(): void
    {
        $good = $this->master();
        $blocked = $this->master('B1');
        $expiry = now('Africa/Kampala')->addYear()->format('d/m/Y');
        $csv = "Product,Price UGX,Reorder level,Batch no,Expiry date,Qty,Unit cost UGX\n"
            ."{$good->name},120,10,b-1,{$expiry},300,70\n"
            ."{$good->name},120,10,b-2,{$expiry},50,72\n"
            ."{$blocked->name},500,,,,,\n"
            ."Made up name,100,,,,,\n"
            .",abc,,,,,\n";
        $file = UploadedFile::fake()->createWithContent('stock.csv', $csv);

        $this->actingAs($this->owner)->post(route('rush-care.counter.import.upload'), ['file' => $file])->assertRedirect(route('rush-care.counter.import'));
        $this->get(route('rush-care.counter.import'))->assertOk()->assertSee('Rows with problems')->assertSee('Made up name')->assertSee('Save 2 rows');
        $this->assertCount(0, $this->items(), 'preview saves nothing');

        $this->post(route('rush-care.counter.import.confirm'))->assertRedirect(route('rush-care.counter.stock'));
        $items = $this->items();
        $this->assertCount(1, $items);
        $this->assertSame(120, $items->first()->price_per_base_unit_ugx);

        $this->context()->set($this->shop->id, 'owner');
        $this->assertSame(350, (int) StockMovement::query()->sum('qty_base_units'));
        $this->context()->clear();

        $this->post(route('rush-care.counter.import.confirm'))->assertRedirect(route('rush-care.counter.import')); // nothing left to confirm
    }

    public function test_master_list_review_stamp(): void
    {
        $admin = User::query()->where('super_user', 1)->first() ?? $this->owner->forceFill(['super_user' => 1]);
        $admin->save();
        $p = $this->master('UNCLASSIFIED');
        $base = ['name' => $p->name, 'base_unit' => 'tablet', 'packs' => 'strip=10, box=100'];

        $this->actingAs($admin)->post(route('rush-care.products.update', $p), $base + ['drug_class' => 'C', 'reviewed' => 1])->assertRedirect();
        $p->refresh();
        $this->assertSame('C', $p->drug_class);
        $this->assertNotNull($p->reviewed_at);
        $this->assertSame(['box' => 100, 'strip' => 10], $p->packUnits()->orderBy('name')->pluck('base_units', 'name')->map(fn ($v) => (int) $v)->all());

        // Changing the class without the tick puts it back under review.
        $this->post(route('rush-care.products.update', $p), $base + ['drug_class' => 'B2'])->assertRedirect();
        $p->refresh();
        $this->assertNull($p->reviewed_at);
        $this->assertSame('NEEDS PHARMACIST REVIEW', $p->review_note);

        // Botble's admin stack ages flash data before assertSessionHasErrors runs, so read the bag directly.
        $this->post(route('rush-care.products.update', $p), ['drug_class' => 'C', 'packs' => 'strip'] + $base)->assertRedirect();
        $this->assertTrue(session('errors')?->has('packs'));
        $this->assertSame('B2', $p->refresh()->drug_class, 'nothing saved on a bad pack list');
    }
}
