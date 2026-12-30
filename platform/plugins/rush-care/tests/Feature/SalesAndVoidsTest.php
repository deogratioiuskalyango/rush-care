<?php

namespace Botble\RushCare\Tests\Feature;

use Botble\ACL\Models\User;
use Botble\ACL\Services\ActivateUserService;
use Botble\RushCare\Models\Batch;
use Botble\RushCare\Models\Membership;
use Botble\RushCare\Models\PackUnit;
use Botble\RushCare\Models\Product;
use Botble\RushCare\Models\Sale;
use Botble\RushCare\Models\SaleVoid;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Models\ShopProduct;
use Botble\RushCare\Models\StockMovement;
use Botble\RushCare\Services\ShopReport;
use Botble\RushCare\Services\StockService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Str;
use LogicException;

/** Sales list, voids, barcodes and the owner's Today numbers. */
class SalesAndVoidsTest extends FeatureTestCase
{
    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->shop = $this->makeShop();
    }

    private function member(string $role, ?Shop $shop = null): User
    {
        $user = new User;
        $user->forceFill([
            'first_name' => ucfirst($role), 'last_name' => 'Test', 'username' => uniqid('rc-'.$role.'-'),
            'email' => uniqid('rc-'.$role.'-').'@rushcare.test', 'password' => bin2hex(random_bytes(8)),
        ])->save();
        app(ActivateUserService::class)->activate($user);
        Membership::query()->create(['user_id' => $user->id, 'shop_id' => ($shop ?? $this->shop)->id, 'role' => $role]);

        return $user;
    }

    /** @return array{0: ShopProduct, 1: Batch} */
    private function stocked(int $qty = 50, ?string $expiry = null, int $reorder = 0, ?Shop $shop = null): array
    {
        $this->context()->set(($shop ?? $this->shop)->id, 'owner');
        $product = Product::query()->create(['name' => 'Report item '.Str::random(5), 'drug_class' => 'C']);
        PackUnit::query()->create(['product_id' => $product->id, 'name' => 'strip', 'base_units' => 10]);
        $item = ShopProduct::query()->create(['product_id' => $product->id, 'price_per_base_unit_ugx' => 100, 'reorder_level' => $reorder]);
        $batch = Batch::query()->create([
            'shop_product_id' => $item->id, 'batch_no' => Str::upper(Str::random(6)), 'expiry_date' => $expiry ?? now()->addYear()->toDateString(), 'unit_cost_ugx' => 60,
        ]);
        StockMovement::query()->create(['batch_id' => $batch->id, 'qty_base_units' => $qty, 'kind' => 'receive', 'occurred_at' => now()]);
        $this->context()->clear();

        return [$item, $batch];
    }

    private function sell(User $user, ShopProduct $item, Batch $batch, int $qty): string
    {
        $id = (string) Str::uuid7();
        $this->actingAs($user)->postJson(route('rush-care.counter.sync.push'), ['sales' => [[
            'id' => $id, 'occurred_at' => now()->toIso8601String(),
            'lines' => [['id' => (string) Str::uuid7(), 'shop_product_id' => $item->id, 'batch_id' => $batch->id, 'qty_base_units' => $qty, 'unit_price_ugx' => 100]],
            'payments' => [['id' => (string) Str::uuid7(), 'method' => 'cash', 'amount_ugx' => $qty * 100, 'tendered_ugx' => $qty * 100, 'reference' => null]],
        ]]])->assertOk()->assertJsonPath('accepted', [$id]);
        $this->context()->clear();

        return $id;
    }

    private function onHand(Batch $batch): int
    {
        $this->context()->set($this->shop->id, 'owner');

        return (int) ($this->app->make(StockService::class)->onHandByBatch()[$batch->id] ?? 0);
    }

    public function test_owner_voids_a_sale_stock_returns_and_totals_drop(): void
    {
        $owner = $this->member('owner');
        [$item, $batch] = $this->stocked(50);
        $keep = $this->sell($owner, $item, $batch, 5);
        $void = $this->sell($owner, $item, $batch, 20);
        $this->assertSame(25, $this->onHand($batch));
        $this->context()->clear();

        $this->actingAs($owner)->get(route('rush-care.counter.sales'))->assertOk()->assertSee('UGX 2,500');
        $this->actingAs($owner)->post(route('rush-care.counter.sale.void', $void), ['reason' => 'Customer returned it unopened'])
            ->assertRedirect(route('rush-care.counter.sale', $void));

        $this->assertSame(45, $this->onHand($batch));
        $this->assertSame(1, SaleVoid::query()->count());
        $this->assertSame(1, StockMovement::query()->where('kind', 'void')->count());
        $this->assertSame(2, Sale::query()->count(), 'the voided sale stays on record');
        $day = $this->app->make(ShopReport::class)->day(now('Africa/Kampala')->toDateString());
        $this->assertSame(['total' => 500, 'count' => 1, 'voids' => 1, 'voided_ugx' => 2000], $day);
        $this->assertNotSame($keep, $void);

        // A second void is refused and writes nothing.
        $this->context()->clear();
        $this->actingAs($owner)->post(route('rush-care.counter.sale.void', $void), ['reason' => 'Again please'])->assertSessionHasErrors('reason');
        $this->assertSame(45, $this->onHand($batch));
        $this->assertSame(1, SaleVoid::query()->count());
    }

    public function test_attendant_cannot_void_and_other_shops_sale_is_404(): void
    {
        $owner = $this->member('owner');
        $attendant = $this->member('attendant');
        [$item, $batch] = $this->stocked();
        $sale = $this->sell($owner, $item, $batch, 1);

        $this->actingAs($attendant)->get(route('rush-care.counter.sale', $sale))->assertOk()->assertDontSee('Void this sale');
        $this->actingAs($attendant)->post(route('rush-care.counter.sale.void', $sale), ['reason' => 'Trying anyway'])->assertForbidden();
        $this->assertSame(0, SaleVoid::query()->withoutGlobalScopes()->where('shop_id', $this->shop->id)->count());

        $other = $this->makeShop(name: 'Other');
        $stranger = $this->member('owner', $other);
        $this->context()->clear();
        $this->actingAs($stranger)->get(route('rush-care.counter.sale', $sale))->assertNotFound();
        $this->actingAs($stranger)->post(route('rush-care.counter.sale.void', $sale), ['reason' => 'Not my shop'])->assertNotFound();
        $this->actingAs($stranger)->get(route('rush-care.counter.sales'))->assertOk()->assertDontSee('UGX 100');
    }

    public function test_void_needs_a_reason(): void
    {
        $owner = $this->member('owner');
        [$item, $batch] = $this->stocked();
        $sale = $this->sell($owner, $item, $batch, 1);
        $this->actingAs($owner)->post(route('rush-care.counter.sale.void', $sale), ['reason' => ' '])->assertSessionHasErrors('reason');
        $this->assertSame(0, SaleVoid::query()->withoutGlobalScopes()->where('shop_id', $this->shop->id)->count());
    }

    public function test_sale_void_rows_are_append_only(): void
    {
        $owner = $this->member('owner');
        [$item, $batch] = $this->stocked();
        $sale = $this->sell($owner, $item, $batch, 1);
        $this->actingAs($owner)->post(route('rush-care.counter.sale.void', $sale), ['reason' => 'Wrong item rung up']);

        $this->context()->set($this->shop->id, 'owner');
        $row = SaleVoid::query()->sole();
        $this->expectException(LogicException::class);
        $row->update(['reason' => 'changed']);
    }

    public function test_barcode_saved_on_stock_in_and_sent_to_the_counter(): void
    {
        $owner = $this->member('owner');
        [$item] = $this->stocked();
        $input = ['shop_product_id' => $item->id, 'batch_no' => 'BC-1', 'expiry_date' => now()->addYear()->toDateString(), 'pack' => 'strip', 'qty' => 1, 'pack_cost_ugx' => 500];

        $this->actingAs($owner)->post(route('rush-care.counter.stock-in.store'), $input + ['barcode' => '6001234567890'])->assertSessionHasNoErrors();
        $this->actingAs($owner)->getJson(route('rush-care.counter.sync.pull'))->assertOk()
            ->assertJsonPath('products.0.barcode', '6001234567890');

        // The same code on a second product in this shop is refused.
        [$second] = $this->stocked();
        $this->actingAs($owner)->post(route('rush-care.counter.stock-in.store'), ['shop_product_id' => $second->id, 'batch_no' => 'BC-2'] + $input + ['barcode' => '6001234567890'])
            ->assertSessionHasErrors('barcode');
        $this->actingAs($owner)->post(route('rush-care.counter.stock-in.store'), ['shop_product_id' => $second->id, 'batch_no' => 'BC-3'] + $input + ['barcode' => '<script>'])
            ->assertSessionHasErrors('barcode');
    }

    public function test_today_page_numbers_and_attention_list(): void
    {
        $owner = $this->member('owner');
        [$item, $batch] = $this->stocked(30);
        $this->stocked(5, expiry: now('Africa/Kampala')->addDays(10)->toDateString());
        $this->stocked(3, reorder: 10);
        $this->sell($owner, $item, $batch, 4);

        // Another shop's sale and stock must not appear.
        $other = $this->makeShop(name: 'Other');
        $stranger = $this->member('owner', $other);
        [$oItem, $oBatch] = $this->stocked(99, shop: $other);
        $this->sell($stranger, $oItem, $oBatch, 50);

        $this->actingAs($owner)->get(route('rush-care.counter.owner'))->assertOk()
            ->assertSee('UGX 400')->assertSee('1 sale')
            ->assertSee('Expiring')->assertSee('Low stock')
            ->assertSee('UGX 2,040') // stock at cost: (26 + 5 + 3) × 60
            ->assertDontSee('UGX 5,000');
    }

    public function test_attendant_sees_sales_but_not_today(): void
    {
        $attendant = $this->member('attendant');
        $this->actingAs($attendant)->get(route('rush-care.counter.sales'))->assertOk()->assertSee('No sales on this day');
        $this->actingAs($attendant)->get(route('rush-care.counter.owner'))->assertForbidden();
    }
}
