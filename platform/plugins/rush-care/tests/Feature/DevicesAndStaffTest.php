<?php

namespace Botble\RushCare\Tests\Feature;

use Botble\ACL\Models\User;
use Botble\RushCare\Domain\PinPolicy;
use Botble\RushCare\Models\Batch;
use Botble\RushCare\Models\Customer;
use Botble\RushCare\Models\Device;
use Botble\RushCare\Models\Product;
use Botble\RushCare\Models\Sale;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Models\ShopProduct;
use Botble\RushCare\Models\Staff;
use Botble\RushCare\Models\StockMovement;
use Botble\RushCare\Services\DeviceService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Paired phones, staff PINs, the token sync API, discounts and credit. */
class DevicesAndStaffTest extends FeatureTestCase
{
    private Shop $shop;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        Cache::flush(); // limiter counters live in the cache
        $this->shop = $this->makeShop();
        $this->owner = $this->makeMember($this->shop, 'owner');
    }

    private function pairedToken(?Shop $shop = null): string
    {
        $this->context()->set(($shop ?? $this->shop)->id, 'owner');
        [, $code] = app(DeviceService::class)->startPairing('Counter phone', $this->owner->id);
        $this->context()->clear();

        return $this->postJson(route('rush-care.api.pair'), ['code' => $code])->assertOk()->json('token');
    }

    /** @return array{0: ShopProduct, 1: Batch} */
    private function stocked(int $qty = 500): array
    {
        $this->context()->set($this->shop->id, 'owner');
        $product = Product::query()->create(['name' => 'Dev item '.Str::random(5), 'drug_class' => 'C']);
        $item = ShopProduct::query()->create(['product_id' => $product->id, 'price_per_base_unit_ugx' => 100]);
        $batch = Batch::query()->create(['shop_product_id' => $item->id, 'batch_no' => Str::upper(Str::random(6)), 'expiry_date' => now()->addYear()->toDateString(), 'unit_cost_ugx' => 60]);
        StockMovement::query()->create(['batch_id' => $batch->id, 'qty_base_units' => $qty, 'kind' => 'receive', 'occurred_at' => now()]);
        $this->context()->clear();

        return [$item, $batch];
    }

    /** @param  array<string, mixed>  $extra */
    private function sale(ShopProduct $item, Batch $batch, int $qty, array $extra = [], ?int $lineTotal = null, ?array $payments = null): array
    {
        $total = $lineTotal ?? $qty * 100;

        return $extra + [
            'id' => (string) Str::uuid7(), 'occurred_at' => now()->toIso8601String(),
            'lines' => [['id' => (string) Str::uuid7(), 'shop_product_id' => $item->id, 'batch_id' => $batch->id, 'qty_base_units' => $qty, 'unit_price_ugx' => 100, 'line_total_ugx' => $lineTotal]],
            'payments' => $payments ?? [['id' => (string) Str::uuid7(), 'method' => 'cash', 'amount_ugx' => $total - ($extra['discount_ugx'] ?? 0), 'tendered_ugx' => $total]],
        ];
    }

    public function test_pairing_code_works_once_and_expires(): void
    {
        $this->context()->set($this->shop->id, 'owner');
        [, $code] = app(DeviceService::class)->startPairing('Phone A', $this->owner->id);
        [$late, $lateCode] = app(DeviceService::class)->startPairing('Phone B', $this->owner->id);
        $late->forceFill(['pair_expires_at' => now()->subMinute()])->save();
        $this->context()->clear();

        $this->postJson(route('rush-care.api.pair'), ['code' => $code])->assertOk()->assertJsonPath('shop.id', $this->shop->id);
        $this->postJson(route('rush-care.api.pair'), ['code' => $code])->assertStatus(422);
        $this->postJson(route('rush-care.api.pair'), ['code' => $lateCode])->assertStatus(422);
        $this->postJson(route('rush-care.api.pair'), ['code' => 'abc123'])->assertStatus(422);
    }

    public function test_token_sees_only_its_shop_and_dies_on_revoke(): void
    {
        [$item] = $this->stocked();
        $other = $this->makeShop(name: 'Other shop');
        $token = $this->pairedToken();
        $otherToken = $this->pairedToken($other);

        $this->withToken($token)->getJson(route('rush-care.api.sync.pull'))->assertOk()
            ->assertJsonPath('shop.id', $this->shop->id)->assertJsonFragment(['id' => $item->id]);
        $this->app['auth']->forgetGuards();
        $this->withToken($otherToken)->getJson(route('rush-care.api.sync.pull'))->assertOk()
            ->assertJsonPath('shop.id', $other->id)->assertJsonMissing(['id' => $item->id]);

        $this->context()->set($this->shop->id, 'owner');
        $device = Device::query()->firstOrFail();
        $this->context()->clear();
        $this->actingAs($this->owner)->post(route('rush-care.counter.team.devices.revoke', $device->id))->assertRedirect();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson(route('rush-care.api.sync.pull'))->assertUnauthorized();
    }

    public function test_syncing_does_not_use_up_pairing_tries(): void
    {
        $token = $this->pairedToken();
        $this->app['auth']->forgetGuards();
        foreach (range(1, 12) as $i) {
            $this->withToken($token)->getJson(route('rush-care.api.sync.pull'))->assertOk();
        }
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->postJson(route('rush-care.api.pair'), ['code' => '000000'])->assertStatus(422);
    }

    public function test_owner_adds_staff_pin_is_hashed_and_weak_pins_refused(): void
    {
        $this->actingAs($this->owner)->post(route('rush-care.counter.team.staff'), ['name' => 'Akiiki', 'role' => 'attendant', 'pin' => '1234'])
            ->assertSessionHasErrors('pin');
        $this->post(route('rush-care.counter.team.staff'), ['name' => 'Akiiki', 'role' => 'attendant', 'pin' => '4821', 'discount_limit_ugx' => 500])
            ->assertRedirect();

        $this->context()->set($this->shop->id, 'owner');
        $staff = Staff::query()->firstOrFail();
        $this->context()->clear();
        $this->assertNotSame('4821', $staff->pin_hash);
        $this->assertSame(PinPolicy::hash('4821', $staff->pin_salt, $staff->pin_iterations), $staff->pin_hash);

        $token = $this->pairedToken();
        $this->app['auth']->forgetGuards(); // a paired phone sends no session cookie
        $pull = $this->withToken($token)->getJson(route('rush-care.api.sync.pull'))->assertOk();
        $this->assertSame([$staff->pin_hash, 500], [$pull->json('staff.0.pin_hash'), $pull->json('staff.0.discount_limit_ugx')]);
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->actingAs($this->owner)->getJson(route('rush-care.counter.sync.pull'))->assertOk()->assertJsonPath('staff', []);
    }

    public function test_attendant_and_pharmacist_cannot_manage_team(): void
    {
        foreach (['attendant', 'pharmacist'] as $role) {
            $this->actingAs($this->makeMember($this->shop, $role))->get(route('rush-care.counter.team'))->assertForbidden();
            $this->post(route('rush-care.counter.team.devices'), ['label' => 'X'])->assertForbidden();
        }
    }

    public function test_device_sale_records_staff_discount_flags_and_credit_customer(): void
    {
        [$item, $batch] = $this->stocked();
        $this->context()->set($this->shop->id, 'owner');
        $staff = new Staff(['name' => 'Akiiki', 'role' => 'attendant', 'discount_limit_ugx' => 100]);
        $staff->forceFill(['pin_hash' => str_repeat('0', 64), 'pin_salt' => str_repeat('0', 32), 'pin_iterations' => 1])->save();
        $this->context()->clear();
        $token = $this->pairedToken();
        $customerId = (string) Str::uuid7();

        $within = $this->sale($item, $batch, 10, ['staff_id' => $staff->id, 'discount_ugx' => 100, 'discount_reason' => 'Regular']);
        $over = $this->sale($item, $batch, 10, ['staff_id' => $staff->id, 'discount_ugx' => 300]);
        $credit = $this->sale($item, $batch, 5, ['staff_id' => $staff->id, 'customer' => ['id' => $customerId, 'name' => 'Mugisha', 'phone' => '0772000000']],
            payments: [['id' => (string) Str::uuid7(), 'method' => 'credit', 'amount_ugx' => 500]]);
        $box = $this->sale($item, $batch, 10, lineTotal: 900); // strip price below list

        $r = $this->withToken($token)->postJson(route('rush-care.api.sync.push'), ['sales' => [$within, $over, $credit, $box]])->assertOk();
        $this->assertCount(4, $r->json('accepted'));
        $this->assertSame(['discount_over_limit', 'discount_without_reason'], $r->json('flagged.'.$over['id']));

        $this->context()->set($this->shop->id, 'owner');
        $sales = Sale::query()->get()->keyBy('id');
        $device = Device::query()->firstOrFail();
        $this->assertSame([900, 100, $staff->id, $device->id], [$sales[$within['id']]->total_ugx, $sales[$within['id']]->discount_ugx, $sales[$within['id']]->staff_id, $sales[$within['id']]->device_id]);
        $this->assertSame($customerId, $sales[$credit['id']]->customer_id);
        $this->assertSame('Mugisha', Customer::query()->findOrFail($customerId)->name);
        $this->assertSame(900, $sales[$box['id']]->total_ugx);
        $this->assertNull($sales[$box['id']]->flags);
        $this->context()->clear();
    }

    public function test_credit_without_customer_is_flagged_not_rejected(): void
    {
        [$item, $batch] = $this->stocked();
        $sale = $this->sale($item, $batch, 1, payments: [['id' => (string) Str::uuid7(), 'method' => 'credit', 'amount_ugx' => 100]]);
        $r = $this->withToken($this->pairedToken())->postJson(route('rush-care.api.sync.push'), ['sales' => [$sale]])->assertOk();
        $this->assertSame(['credit_without_customer'], $r->json('flagged.'.$sale['id']));
    }

    public function test_a_full_offline_day_of_100_sales_syncs_once(): void
    {
        [$item, $batch] = $this->stocked(1000);
        $token = $this->pairedToken();
        $sales = array_map(fn ($i) => $this->sale($item, $batch, 1 + $i % 5), range(0, 99));
        $expected = array_sum(array_map(fn ($s) => $s['lines'][0]['qty_base_units'], $sales));

        foreach ([1, 2] as $attempt) { // the second push is a retry after a lost response
            $r = $this->withToken($token)->postJson(route('rush-care.api.sync.push'), ['sales' => $sales])->assertOk();
            $this->assertCount(100, $r->json('accepted'), "attempt {$attempt}");
        }

        $this->context()->set($this->shop->id, 'owner');
        $this->assertSame(100, Sale::query()->count());
        $this->assertSame(1000 - $expected, (int) StockMovement::query()->where('batch_id', $batch->id)->sum('qty_base_units'));
        $this->assertSame($expected * 100, (int) Sale::query()->sum('total_ugx'));
        $this->context()->clear();
    }
}
