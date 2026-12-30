<?php

namespace Botble\RushCare\Tests\Feature;

use Botble\Ecommerce\Events\OrderCancelledEvent;
use Botble\Ecommerce\Events\OrderPlacedEvent;
use Botble\Ecommerce\Models\Order;
use Botble\RushCare\Listeners\RecordWebOrderStock;
use Botble\RushCare\Models\Batch;
use Botble\RushCare\Models\DeliveryZone;
use Botble\RushCare\Models\PackUnit;
use Botble\RushCare\Models\Payment;
use Botble\RushCare\Models\Product;
use Botble\RushCare\Models\Sale;
use Botble\RushCare\Models\SaleLine;
use Botble\RushCare\Models\SaleVoid;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Models\ShopProduct;
use Botble\RushCare\Models\StockMovement;
use Botble\RushCare\Models\StorefrontLink;
use Botble\RushCare\Services\SaleIngestService;
use Botble\RushCare\Services\StorefrontStock;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** One ledger: the website sells the storefront shop's stock, and web orders are sales on it. */
class StorefrontStockTest extends FeatureTestCase
{
    private Shop $shop;

    private ShopProduct $item;

    private int $ecProductId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = $this->makeShop(Shop::RETAIL_PHARMACY, 'Web shop');
        config(['plugins.rush-care.rush-care.storefront.shop_id' => $this->shop->id]);

        $this->context()->set($this->shop->id, 'owner');
        $product = Product::query()->create(['name' => 'Web paracetamol '.Str::random(5), 'drug_class' => 'C', 'base_unit' => 'tablet']);
        PackUnit::query()->create(['product_id' => $product->id, 'name' => 'strip', 'base_units' => 10]);
        $this->item = ShopProduct::query()->create(['product_id' => $product->id, 'price_per_base_unit_ugx' => 100]);
        $this->ecProductId = (int) DB::table('ec_products')->insertGetId([
            'name' => 'Paracetamol strip', 'price' => 1000, 'quantity' => 0, 'status' => 'published',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        // One website item = one strip of 10 tablets.
        StorefrontLink::query()->create(['ec_product_id' => $this->ecProductId, 'shop_product_id' => $this->item->id, 'base_units_per_item' => 10]);
        $this->context()->clear();
    }

    private function batch(int $qty, string $expiry, ?string $blocked = null): Batch
    {
        $this->context()->set($this->shop->id, 'owner');
        $batch = Batch::query()->create([
            'shop_product_id' => $this->item->id, 'batch_no' => Str::upper(Str::random(6)), 'expiry_date' => $expiry,
            'unit_cost_ugx' => 50, 'blocked_reason' => $blocked,
        ]);
        StockMovement::query()->create(['batch_id' => $batch->id, 'qty_base_units' => $qty, 'kind' => 'receive', 'occurred_at' => now()]);
        $this->context()->clear();

        return $batch;
    }

    private function websiteQty(): int
    {
        return (int) DB::table('ec_products')->where('id', $this->ecProductId)->value('quantity');
    }

    private function order(int $items, int $price = 1000): Order
    {
        $order = Order::query()->create(['code' => '#W'.random_int(100000, 999999), 'amount' => $items * $price, 'sub_total' => $items * $price, 'status' => 'pending', 'is_finished' => 1]);
        DB::table('ec_order_product')->insert(['order_id' => $order->id, 'qty' => $items, 'price' => $price, 'product_id' => $this->ecProductId,
            'product_name' => 'Paracetamol strip', 'created_at' => now(), 'updated_at' => now()]);

        return $order;
    }

    /** What Botble does after its order events, then the end of the request. */
    private function finishRequest(int $botbleDelta): void
    {
        DB::table('ec_products')->where('id', $this->ecProductId)->update(['quantity' => max(0, $this->websiteQty() + $botbleDelta)]);
        $this->app->terminate();
    }

    private function place(Order $order): void
    {
        $this->app->make(RecordWebOrderStock::class)->handle(new OrderPlacedEvent($order));
        $this->finishRequest(-(int) DB::table('ec_order_product')->where('order_id', $order->id)->sum('qty'));
    }

    public function test_the_listener_is_registered_for_placed_and_cancelled_orders(): void
    {
        $events = $this->app['events'];
        foreach ([OrderPlacedEvent::class, OrderCancelledEvent::class] as $event) {
            $this->assertContains(RecordWebOrderStock::class, array_map(fn ($l) => is_string($l) ? $l : null, $events->getRawListeners()[$event] ?? []));
        }
    }

    public function test_sync_counts_only_sellable_batches(): void
    {
        $this->batch(35, now()->addYear()->toDateString());
        $this->batch(100, now('Africa/Kampala')->toDateString());          // expires today: not sellable
        $this->batch(100, now()->addYear()->toDateString(), 'recalled');   // recalled: not sellable

        $this->assertSame(1, $this->app->make(StorefrontStock::class)->sync());
        $this->assertSame(3, $this->websiteQty()); // 35 tablets = 3 whole strips
        $this->assertSame('in_stock', DB::table('ec_products')->where('id', $this->ecProductId)->value('stock_status'));
    }

    public function test_a_web_order_is_a_sale_on_the_ledger_and_lowers_the_website_quantity(): void
    {
        $soon = $this->batch(15, now()->addMonths(2)->toDateString());
        $later = $this->batch(50, now()->addYear()->toDateString());
        $this->app->make(StorefrontStock::class)->sync();
        $this->assertSame(6, $this->websiteQty());

        $order = $this->order(2, 1000);
        $this->place($order);

        $this->context()->set($this->shop->id, 'owner');
        $sale = Sale::query()->sole();
        $this->assertSame(2000, (int) $sale->getAttribute('total_ugx'));
        $this->assertNull($sale->getAttribute('flags'));
        $lines = SaleLine::query()->orderBy('qty_base_units')->get();
        // FEFO: the batch expiring first goes first, then the rest from the next one.
        $this->assertSame([[$later->id, 5], [$soon->id, 15]], $lines->map(fn ($l) => [$l->getAttribute('batch_id'), (int) $l->getAttribute('qty_base_units')])->all());
        $this->assertSame(2000, (int) $lines->sum(fn ($l) => (int) $l->getAttribute('line_total_ugx')));
        $this->assertSame('web', Payment::query()->sole()->getAttribute('method'));
        $this->assertSame(45, (int) StockMovement::query()->sum('qty_base_units'));
        $this->context()->clear();

        // Botble lowered its copy by 2 too; the sync after the request sets it from the ledger, not twice.
        $this->assertSame(4, $this->websiteQty());
    }

    public function test_the_same_order_recorded_twice_stores_one_sale(): void
    {
        $this->batch(100, now()->addYear()->toDateString());
        $order = $this->order(3);
        $this->place($order);
        $this->app->make(StorefrontStock::class)->recordOrder($order);

        $this->context()->set($this->shop->id, 'owner');
        $this->assertSame(1, Sale::query()->count());
        $this->assertSame(70, (int) StockMovement::query()->sum('qty_base_units'));
    }

    public function test_cancelling_the_order_puts_the_stock_back(): void
    {
        $this->batch(100, now()->addYear()->toDateString());
        $order = $this->order(4);
        $this->place($order);
        $this->assertSame(6, $this->websiteQty());

        $this->app->make(RecordWebOrderStock::class)->handle(new OrderCancelledEvent($order));
        $this->finishRequest(4); // Botble restocks its copy after the event
        $this->app->make(RecordWebOrderStock::class)->handle(new OrderCancelledEvent($order)); // twice: no second void

        $this->context()->set($this->shop->id, 'owner');
        $this->assertSame(100, (int) StockMovement::query()->sum('qty_base_units'));
        $this->assertSame(1, SaleVoid::query()->count());
        $this->context()->clear();
        $this->assertSame(10, $this->websiteQty());
    }

    public function test_a_counter_sale_lowers_the_website_quantity(): void
    {
        $batch = $this->batch(30, now()->addYear()->toDateString());
        $this->app->make(StorefrontStock::class)->sync();
        $this->assertSame(3, $this->websiteQty());

        $this->context()->set($this->shop->id, 'owner');
        $this->app->make(SaleIngestService::class)->ingest([[
            'id' => (string) Str::uuid7(), 'occurred_at' => now()->toIso8601String(),
            'lines' => [['id' => (string) Str::uuid7(), 'shop_product_id' => $this->item->id, 'batch_id' => $batch->id, 'qty_base_units' => 12, 'unit_price_ugx' => 100]],
            'payments' => [['id' => (string) Str::uuid7(), 'method' => 'cash', 'amount_ugx' => 1200, 'tendered_ugx' => 1200, 'reference' => null]],
        ]], null);
        $this->context()->clear();

        $this->assertSame(1, $this->websiteQty()); // 18 tablets left = 1 strip
    }

    public function test_an_order_with_no_sellable_batch_stores_nothing_and_does_not_throw(): void
    {
        $this->batch(100, now()->subDay()->toDateString()); // expired
        $this->place($this->order(1));

        $this->context()->set($this->shop->id, 'owner');
        $this->assertSame(0, Sale::query()->count());
        $this->context()->clear();
        $this->assertSame(0, $this->websiteQty());
        $this->assertSame('out_of_stock', DB::table('ec_products')->where('id', $this->ecProductId)->value('stock_status'));
    }

    public function test_other_shops_ledgers_do_not_touch_the_website(): void
    {
        $this->batch(30, now()->addYear()->toDateString());
        DB::table('ec_products')->where('id', $this->ecProductId)->update(['quantity' => 99]);
        $this->app->make(StorefrontStock::class)->changed((string) Str::uuid());
        $this->assertSame(99, $this->websiteQty());
    }

    public function test_admin_links_a_website_product_and_sees_the_shop_stock(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->batch(40, now()->addYear()->toDateString());
        $admin = $this->makeMember($this->makeShop(Shop::DRUG_SHOP, 'Admin home'), 'owner');
        $admin->forceFill(['super_user' => 1])->save();
        $this->context()->set($this->shop->id, 'owner');
        StorefrontLink::query()->delete();
        $this->context()->clear();

        $this->actingAs($admin)->get(route('rush-care.storefront.index', ['q' => 'Paracetamol strip']))->assertOk()->assertSee('Not linked');
        $this->actingAs($admin)->post(route('rush-care.storefront.link', $this->ecProductId), ['shop_product_id' => $this->item->id, 'base_units_per_item' => 20])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(2, $this->websiteQty());

        // A product with sizes can't be linked: its orders carry each size's own id.
        DB::table('ec_product_variations')->insert(['product_id' => $this->ecProductId + 100000, 'configurable_product_id' => $this->ecProductId]);
        $this->actingAs($admin)->post(route('rush-care.storefront.link', $this->ecProductId), ['shop_product_id' => $this->item->id, 'base_units_per_item' => 10])
            ->assertSessionHas('rc_err');
        DB::table('ec_product_variations')->where('configurable_product_id', $this->ecProductId)->delete();

        // An item from another shop can't be linked.
        $this->context()->set($other = $this->makeShop()->id, 'owner');
        $foreign = ShopProduct::query()->create(['local_name' => 'Other shop soap', 'price_per_base_unit_ugx' => 100]);
        $this->context()->clear();
        $this->actingAs($admin)->post(route('rush-care.storefront.link', $this->ecProductId), ['shop_product_id' => $foreign->id, 'base_units_per_item' => 1])
            ->assertSessionHasErrors('shop_product_id');
    }

    public function test_product_page_facts_come_from_the_linked_master_product(): void
    {
        $stock = $this->app->make(StorefrontStock::class);
        $this->assertSame(['nda_reg_no' => null, 'cold_chain' => false], $stock->facts($this->ecProductId));

        $this->item->product?->forceFill(['nda_reg_no' => 'NDA/MAL/HDP/1234', 'cold_chain' => true])->save();
        $this->assertSame(['nda_reg_no' => 'NDA/MAL/HDP/1234', 'cold_chain' => true], $stock->facts($this->ecProductId));
        $this->assertSame(['nda_reg_no' => null, 'cold_chain' => false], $stock->facts(PHP_INT_MAX));
    }

    public function test_ticking_keep_cold_without_the_pharmacist_check_puts_the_product_back_for_review(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $admin = $this->makeMember($this->makeShop(Shop::DRUG_SHOP, 'Admin home'), 'owner');
        $admin->forceFill(['super_user' => 1])->save();
        $product = $this->item->product;
        $this->assertNotNull($product);
        $product->forceFill(['reviewed_at' => now(), 'reviewed_by' => $admin->id])->save();

        $this->actingAs($admin)->post(route('rush-care.products.update', $product), [
            'name' => $product->name, 'base_unit' => 'tablet', 'drug_class' => 'C', 'cold_chain' => 1, 'nda_reg_no' => ' NDA/1 ',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertTrue($product->cold_chain);
        $this->assertSame('NDA/1', $product->nda_reg_no);
        $this->assertNull($product->getAttribute('reviewed_at'));
    }

    public function test_checkout_refuses_keep_cold_items_outside_cold_chain_zones(): void
    {
        DB::table('rc_delivery_zones')->update(['active' => false]); // the dev DB's own zones stay out of it
        DeliveryZone::query()->create(['name' => 'Cold test', 'keywords' => ['Ntinda'], 'active' => true, 'cold_chain_ok' => true, 'order' => 0]);
        DeliveryZone::query()->create(['name' => 'Warm test', 'keywords' => ['Kansanga'], 'active' => true, 'order' => 1]);
        $cart = collect([(object) ['id' => $this->ecProductId]]);
        $checkout = fn (string $address) => do_action('ecommerce_post_checkout', $cart, request(), 'token', ['address' => $address, 'city' => 'Kampala']);

        $checkout('Plot 1, Kansanga'); // not keep-cold yet: anywhere is fine
        $this->item->product?->forceFill(['cold_chain' => true])->save();
        $checkout('Plot 4, Ntinda');

        try {
            $checkout('Plot 1, Kansanga');
            $this->fail('A keep-cold item went to a zone without cold delivery.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Paracetamol strip', $e->getMessage());
        }
    }

    public function test_admin_marks_a_zone_cold_chain_ok(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $admin = $this->makeMember($this->makeShop(Shop::DRUG_SHOP, 'Admin home'), 'owner');
        $admin->forceFill(['super_user' => 1])->save();

        $this->actingAs($admin)->post(route('rush-care.zones.store'), ['name' => 'Cold zone test', 'keywords' => 'Ntinda', 'cold_chain_ok' => 1])->assertSessionHasNoErrors();
        $zone = DeliveryZone::query()->where('name', 'Cold zone test')->sole();
        $this->assertTrue($zone->cold_chain_ok);
        $this->actingAs($admin)->post(route('rush-care.zones.update', $zone), ['name' => 'Cold zone test', 'keywords' => 'Ntinda', 'cold_chain_ok' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($zone->refresh()->cold_chain_ok);
    }
}
