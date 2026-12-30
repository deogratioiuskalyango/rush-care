<?php

namespace Botble\RushCare\Tests\Feature;

use Botble\ACL\Models\User;
use Botble\ACL\Services\ActivateUserService;
use Botble\RushCare\Models\AuditLog;
use Botble\RushCare\Models\Batch;
use Botble\RushCare\Models\Membership;
use Botble\RushCare\Models\PackUnit;
use Botble\RushCare\Models\Product;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Models\ShopProduct;
use Botble\RushCare\Models\StockMovement;
use Botble\RushCare\Services\StockService;
use DomainException;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;

class StockInTest extends FeatureTestCase
{
    private function shopWith(string $outlet, string $class): ShopProduct
    {
        $shop = $this->makeShop($outlet);
        $this->context()->set($shop->id, 'owner');
        $product = Product::query()->create(['name' => "Test {$class} tablets", 'drug_class' => $class]);
        PackUnit::query()->create(['product_id' => $product->id, 'name' => 'strip', 'base_units' => 10]);

        return ShopProduct::query()->create(['product_id' => $product->id, 'price_per_base_unit_ugx' => 100]);
    }

    /** @return array{shop_product_id: string, batch_no: string, expiry_date: string, pack: string, qty: int, pack_cost_ugx: int, supplier: string} */
    private function input(ShopProduct $item, array $over = []): array
    {
        return array_merge([
            'shop_product_id' => $item->id, 'batch_no' => 'AB-1', 'expiry_date' => now()->addYear()->toDateString(),
            'pack' => 'strip', 'qty' => 3, 'pack_cost_ugx' => 550, 'supplier' => 'Kampala Wholesale',
        ], $over);
    }

    public function test_receive_creates_batch_movement_and_audit(): void
    {
        $item = $this->shopWith(Shop::DRUG_SHOP, 'C');
        $service = $this->app->make(StockService::class);

        $service->receive($this->input($item), 1);
        $service->receive($this->input($item, ['qty' => 1]), 1); // same batch again adds stock

        $batch = Batch::query()->sole();
        $this->assertSame(55, $batch->unit_cost_ugx);
        $this->assertSame([30, 10], StockMovement::query()->orderBy('qty_base_units', 'desc')->pluck('qty_base_units')->all());
        $this->assertSame(40, $service->onHandByBatch()[$batch->id]);
        $this->assertSame(2, AuditLog::query()->where('action', 'stock.receive')->count());
    }

    public function test_same_batch_number_with_other_expiry_is_refused(): void
    {
        $item = $this->shopWith(Shop::DRUG_SHOP, 'C');
        $service = $this->app->make(StockService::class);
        $service->receive($this->input($item), 1);

        $this->expectException(DomainException::class);
        $service->receive($this->input($item, ['expiry_date' => now()->addYears(2)->toDateString()]), 1);
    }

    public function test_drug_shop_cannot_stock_class_b_or_unclassified(): void
    {
        foreach (['B1', 'UNCLASSIFIED'] as $class) {
            $item = $this->shopWith(Shop::DRUG_SHOP, $class);
            try {
                $this->app->make(StockService::class)->receive($this->input($item), 1);
                $this->fail("Class {$class} was stocked in a drug shop");
            } catch (DomainException) {
                $this->assertSame(0, Batch::query()->count());
            }
        }
    }

    public function test_pharmacy_can_stock_class_b(): void
    {
        $item = $this->shopWith(Shop::RETAIL_PHARMACY, 'B1');
        $this->app->make(StockService::class)->receive($this->input($item), 1);
        $this->assertSame(1, Batch::query()->count());
    }

    /** A plain (non-super) admin user: shop access must come from rc_memberships alone. */
    private function plainUser(): User
    {
        $user = User::query()->forceCreate([
            'first_name' => 'Test', 'last_name' => 'Owner', 'username' => 'rc-test-'.uniqid(),
            'email' => uniqid('rc-test-').'@rushcare.test', 'password' => bin2hex(random_bytes(8)),
        ]);
        app(ActivateUserService::class)->activate($user);

        return $user;
    }

    public function test_http_stock_in_and_isolation(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $item = $this->shopWith(Shop::DRUG_SHOP, 'C');
        $user = $this->plainUser();
        Membership::query()->create(['user_id' => $user->id, 'shop_id' => $item->shop_id, 'role' => 'owner']);
        $this->context()->clear();

        $this->actingAs($user)->get(route('rush-care.counter.stock'))->assertOk()->assertSee('Test C tablets');
        $this->actingAs($user)->post(route('rush-care.counter.stock-in.store'), $this->input($item))
            ->assertRedirect(route('rush-care.counter.stock-in'));

        // Another shop's product id fails validation; nothing is written for it.
        $this->context()->clear();
        $other = $this->shopWith(Shop::DRUG_SHOP, 'C');
        $this->context()->clear();
        $this->actingAs($user)->post(route('rush-care.counter.stock-in.store'), $this->input($other))
            ->assertSessionHasErrors('shop_product_id');
        $this->context()->set($other->shop_id, 'owner');
        $this->assertSame(0, Batch::query()->count());
    }

    public function test_user_without_a_shop_gets_403(): void
    {
        $user = $this->plainUser();

        $this->actingAs($user)->get(route('rush-care.counter.stock'))->assertForbidden();
    }
}
