<?php

namespace Botble\RushCare\Tests\Feature;

use Botble\ACL\Models\User;
use Botble\ACL\Services\ActivateUserService;
use Botble\RushCare\Models\Batch;
use Botble\RushCare\Models\Membership;
use Botble\RushCare\Models\Product;
use Botble\RushCare\Models\Sale;
use Botble\RushCare\Models\SaleLine;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Models\ShopProduct;
use Botble\RushCare\Models\StockMovement;
use Botble\RushCare\Services\StockService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use LogicException;

class SyncTest extends FeatureTestCase
{
    private User $user;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->user = new User;
        $this->user->forceFill([
            'first_name' => 'Sync', 'last_name' => 'Test', 'username' => uniqid('rc-sync-'),
            'email' => uniqid('rc-sync-').'@rushcare.test', 'password' => bin2hex(random_bytes(8)),
        ])->save();
        app(ActivateUserService::class)->activate($this->user);
        $this->shop = $this->makeShop();
        Membership::query()->create(['user_id' => $this->user->id, 'shop_id' => $this->shop->id, 'role' => 'owner']);
    }

    /** @return array{0: ShopProduct, 1: Batch} */
    private function stocked(int $qty = 50, ?string $expiry = null, ?string $blocked = null, string $class = 'C'): array
    {
        $this->context()->set($this->shop->id, 'owner');
        $product = Product::query()->create(['name' => 'Sync test '.Str::random(6), 'drug_class' => $class]);
        $item = ShopProduct::query()->create(['product_id' => $product->id, 'price_per_base_unit_ugx' => 100]);
        $batch = Batch::query()->create([
            'shop_product_id' => $item->id, 'batch_no' => Str::random(8), 'expiry_date' => $expiry ?? now()->addYear()->toDateString(),
            'unit_cost_ugx' => 60, 'blocked_reason' => $blocked,
        ]);
        StockMovement::query()->create(['batch_id' => $batch->id, 'qty_base_units' => $qty, 'kind' => 'receive', 'occurred_at' => now()]);
        $this->context()->clear();

        return [$item, $batch];
    }

    /** @return array<string, mixed> */
    private function sale(ShopProduct $item, Batch $batch, int $qty, ?int $tendered = null): array
    {
        $total = $qty * 100;

        return [
            'id' => (string) Str::uuid7(), 'occurred_at' => now()->toIso8601String(),
            'lines' => [['id' => (string) Str::uuid7(), 'shop_product_id' => $item->id, 'batch_id' => $batch->id, 'qty_base_units' => $qty, 'unit_price_ugx' => 100]],
            'payments' => [['id' => (string) Str::uuid7(), 'method' => 'cash', 'amount_ugx' => $total, 'tendered_ugx' => $tendered ?? $total, 'reference' => null]],
        ];
    }

    private function push(array $sales): TestResponse
    {
        return $this->actingAs($this->user)->postJson(route('rush-care.counter.sync.push'), ['sales' => $sales]);
    }

    public function test_sale_is_stored_once_even_when_sent_three_times(): void
    {
        [$item, $batch] = $this->stocked();
        $sale = $this->sale($item, $batch, 20, 5000);

        foreach (range(1, 3) as $_) {
            $this->push([$sale])->assertOk()->assertJson(['accepted' => [$sale['id']], 'flagged' => [], 'rejected' => []]);
        }

        $this->context()->set($this->shop->id, 'owner');
        $stored = Sale::query()->sole();
        $this->assertSame(2000, (int) $stored->total_ugx);
        $this->assertSame(1, SaleLine::query()->count());
        $this->assertSame(30, $this->app->make(StockService::class)->onHandByBatch()[$batch->id]);
        $this->assertSame(3000, (int) \DB::table('rc_payments')->where('sale_id', $sale['id'])->value('change_ugx'));
    }

    public function test_expired_and_oversold_sales_are_kept_and_flagged(): void
    {
        [$item, $batch] = $this->stocked(qty: 2, expiry: now('Africa/Kampala')->toDateString());
        $sale = $this->sale($item, $batch, 5);

        $this->push([$sale])->assertOk()
            ->assertJsonPath('accepted', [$sale['id']])
            ->assertJsonPath("flagged.{$sale['id']}", ['rule_violation:expired', 'oversold']);

        $this->context()->set($this->shop->id, 'owner');
        $this->assertSame(-3, $this->app->make(StockService::class)->onHandByBatch()[$batch->id]);
    }

    public function test_class_b_in_drug_shop_is_flagged(): void
    {
        [$item, $batch] = $this->stocked(class: 'B1');
        $sale = $this->sale($item, $batch, 1);
        $this->push([$sale])->assertOk()->assertJsonPath("flagged.{$sale['id']}", ['rule_violation:class_not_allowed']);
    }

    public function test_other_shops_batch_is_rejected_and_nothing_is_written(): void
    {
        $other = $this->makeShop(name: 'Other');
        $this->context()->set($other->id, 'owner');
        $p = Product::query()->create(['name' => 'Other shop item', 'drug_class' => 'C']);
        $item = ShopProduct::query()->create(['product_id' => $p->id, 'price_per_base_unit_ugx' => 100]);
        $batch = Batch::query()->create(['shop_product_id' => $item->id, 'batch_no' => 'X1', 'expiry_date' => '2030-01-01', 'unit_cost_ugx' => 1]);
        $this->context()->clear();

        $sale = $this->sale($item, $batch, 1);
        $this->push([$sale])->assertOk()->assertJsonPath("rejected.{$sale['id']}", 'unknown_batch');
        $this->assertDatabaseMissing('rc_sales', ['id' => $sale['id']]);
    }

    public function test_bad_shapes_get_422(): void
    {
        [$item, $batch] = $this->stocked();
        $sale = $this->sale($item, $batch, 1);
        $sale['lines'][0]['qty_base_units'] = 1.5;
        $this->push([$sale])->assertStatus(422);
        $this->push(array_fill(0, 201, $this->sale($item, $batch, 1)))->assertStatus(422);
    }

    public function test_pull_sends_only_this_shops_catalog(): void
    {
        [$item, $batch] = $this->stocked(qty: 7, blocked: 'recalled');
        $this->makeShop(name: 'Not mine');

        $this->actingAs($this->user)->getJson(route('rush-care.counter.sync.pull'))->assertOk()
            ->assertJsonPath('shop.outlet_type', 'drug_shop')
            ->assertJsonCount(1, 'products')
            ->assertJsonPath('products.0.id', $item->id)
            ->assertJsonPath('products.0.batches.0.on_hand', 7)
            ->assertJsonPath('products.0.batches.0.blocked_reason', 'recalled');
    }

    public function test_sell_page_and_static_counter_files(): void
    {
        $this->actingAs($this->user)->get(route('rush-care.counter.sell'))->assertOk()
            ->assertSee('counter\\/api\\/sync\\/push', false);
        $this->get(route('rush-care.counter.asset', 'rules.js'))->assertOk()->assertHeader('Content-Type', 'text/javascript; charset=utf-8');
        $this->get('/counter/assets/nope.js')->assertNotFound();
        $this->get(route('rush-care.counter.sw'))->assertOk()->assertHeader('Service-Worker-Allowed', '/counter');
        $this->get(route('rush-care.counter.manifest'))->assertOk()->assertJsonPath('scope', '/counter');
    }

    public function test_sales_are_append_only(): void
    {
        [$item, $batch] = $this->stocked();
        $sale = $this->sale($item, $batch, 1);
        $this->push([$sale])->assertOk();
        $this->context()->set($this->shop->id, 'owner');

        $this->expectException(LogicException::class);
        Sale::query()->sole()->delete();
    }
}
