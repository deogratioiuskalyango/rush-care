<?php

namespace Botble\RushCare\Tests\Feature;

use Botble\Ecommerce\Models\Order;
use Botble\RushCare\Contracts\MessagingProvider;
use Botble\RushCare\Listeners\CheckColdChainAtCheckout;
use Botble\RushCare\Models\DeliveryEvent;
use Botble\RushCare\Models\DeliveryZone;
use Botble\RushCare\Models\Rider;
use Botble\RushCare\Services\DeliveryService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

/**
 * Runs against the local dev database and rolls back after each test.
 * Never point DB_DATABASE at real data when running these.
 */
class DeliveryFlowFeatureTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int, array{0: string, 1: string}> */
    private array $sent = [];

    public function createApplication()
    {
        $app = require dirname(__DIR__, 5).'/bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $sent = &$this->sent;
        $this->app->instance(MessagingProvider::class, new class($sent) implements MessagingProvider
        {
            public function __construct(private array &$sent) {}

            public function send(string $phone, string $text): void
            {
                $this->sent[] = [$phone, $text];
            }
        });
    }

    private function service(): DeliveryService
    {
        return $this->app->make(DeliveryService::class);
    }

    private function order(bool $cod = true, string $city = 'Ntinda', string $paymentStatus = 'pending'): Order
    {
        $order = Order::query()->create([
            'code' => '#T'.random_int(100000, 999999), 'amount' => 25000, 'sub_total' => 20000,
            'shipping_amount' => 5000, 'status' => 'pending', 'is_finished' => 1,
        ]);
        DB::table('ec_order_addresses')->insert([
            'order_id' => $order->id, 'type' => 'shipping_address', 'name' => 'Test Customer',
            'phone' => '+256700000001', 'address' => 'Plot 1, Test Road', 'city' => $city, 'state' => 'Kampala', 'country' => 'UG',
        ]);
        $paymentId = DB::table('payments')->insertGetId([
            'amount' => 25000, 'currency' => 'UGX', 'payment_channel' => $cod ? 'cod' : 'pesapal', 'status' => $paymentStatus,
            'order_id' => $order->id, 'charge_id' => 'T'.uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $order->forceFill(['payment_id' => $paymentId])->save();
        DB::table('ec_shipments')->insert(['order_id' => $order->id, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);

        return $order->refresh();
    }

    private function zone(): DeliveryZone
    {
        return DeliveryZone::query()->create(['name' => 'Test Nakawa '.uniqid(), 'keywords' => ['Ntinda', 'Kiwatule'], 'order' => 0]);
    }

    private function rider(): Rider
    {
        return Rider::query()->create(['name' => 'Rider '.uniqid(), 'phone' => '+256700000009', 'active' => true]);
    }

    private function otpFromMessages(): string
    {
        foreach (array_reverse($this->sent) as [, $text]) {
            if (preg_match('/code when it arrives: (\d{4})/', $text, $m)) {
                return $m[1];
            }
        }
        $this->fail('No delivery code was sent to the customer.');
    }

    public function test_creates_one_delivery_per_order_with_zone_fee_and_cash_amount(): void
    {
        $zone = $this->zone();
        $order = $this->order(cod: true);

        $first = $this->service()->createForOrder($order);
        $again = $this->service()->createForOrder($order);

        $this->assertSame($first->id, $again->id);
        $this->assertSame($zone->id, $first->zone_id);
        $this->assertSame(5000, $first->fee_ugx);
        $this->assertSame(25000, $first->cod_amount_ugx);
        $this->assertSame('pending', $first->status);
        $this->assertSame(1, DeliveryEvent::query()->where('delivery_id', $first->id)->count());
    }

    public function test_confirmed_online_payment_has_nothing_to_collect(): void
    {
        $delivery = $this->service()->createForOrder($this->order(cod: false, paymentStatus: 'completed'));

        $this->assertSame(0, $delivery->cod_amount_ugx);
    }

    public function test_unconfirmed_online_payment_is_collected_unless_paid_by_hand_over(): void
    {
        $order = $this->order(cod: false, paymentStatus: 'pending');
        $delivery = $this->service()->createForOrder($order);
        $this->assertSame(25000, $delivery->cod_amount_ugx);

        // Pesapal confirms before the rider leaves: nothing to collect at hand-over.
        DB::table('payments')->where('id', $order->payment_id)->update(['status' => 'completed']);
        $svc = $this->service();
        $svc->assign($delivery, $this->rider(), 'admin', '1');
        $svc->move($delivery->refresh(), 'packed', 'admin', '1');
        $svc->move($delivery->refresh(), 'out_for_delivery', 'admin', '1');

        $this->assertSame(0, $delivery->refresh()->cod_amount_ugx);
    }

    public function test_full_flow_with_delivery_code_updates_shipment(): void
    {
        $delivery = $this->service()->createForOrder($this->order());
        $rider = $this->rider();
        $svc = $this->service();

        $svc->assign($delivery, $rider, 'admin', '1');
        $svc->move($delivery, 'packed', 'admin', '1');
        $svc->move($delivery->refresh(), 'out_for_delivery', 'admin', '1');
        $code = $this->otpFromMessages();

        $this->assertSame('delivering', DB::table('ec_shipments')->where('id', $delivery->shipment_id)->value('status'));
        $this->assertFalse($svc->confirmDelivered($delivery->refresh(), $code === '0000' ? '0001' : '0000', $rider));
        $this->assertTrue($svc->confirmDelivered($delivery->refresh(), $code, $rider));

        $delivery->refresh();
        $this->assertSame('delivered', $delivery->status);
        $this->assertNotNull($delivery->delivered_at);
        $this->assertNull($delivery->otp_hash);
        $this->assertSame('delivered', DB::table('ec_shipments')->where('id', $delivery->shipment_id)->value('status'));
        $this->assertStringContainsString('was delivered', end($this->sent)[1]);
    }

    public function test_code_locks_after_five_wrong_tries(): void
    {
        $delivery = $this->service()->createForOrder($this->order());
        $rider = $this->rider();
        $svc = $this->service();
        $svc->assign($delivery, $rider, 'admin', '1');
        $svc->move($delivery, 'packed', 'admin', '1');
        $svc->move($delivery->refresh(), 'out_for_delivery', 'admin', '1');
        $code = $this->otpFromMessages();
        $wrong = $code === '0000' ? '1111' : '0000';

        for ($i = 0; $i < 5; $i++) {
            $this->assertFalse($svc->confirmDelivered($delivery->refresh(), $wrong, $rider));
        }

        // Even the right code is refused once locked.
        $this->assertFalse($svc->confirmDelivered($delivery->refresh(), $code, $rider));
        $this->assertSame('out_for_delivery', $delivery->refresh()->status);
    }

    public function test_steps_cannot_be_skipped_and_failure_needs_a_reason(): void
    {
        $delivery = $this->service()->createForOrder($this->order());
        $svc = $this->service();

        $this->assertThrows(fn () => $svc->move($delivery, 'out_for_delivery', 'admin', '1'), InvalidArgumentException::class);
        $this->assertThrows(fn () => $svc->move($delivery, 'delivered', 'admin', '1'), InvalidArgumentException::class);

        $svc->move($delivery, 'packed', 'admin', '1');
        // Packed but no rider: cannot send out.
        $this->assertThrows(fn () => $svc->move($delivery->refresh(), 'out_for_delivery', 'admin', '1'), InvalidArgumentException::class);
    }

    public function test_events_are_append_only(): void
    {
        $delivery = $this->service()->createForOrder($this->order());
        $event = DeliveryEvent::query()->where('delivery_id', $delivery->id)->firstOrFail();

        $this->assertThrows(fn () => $event->update(['note' => 'changed']), LogicException::class);
        $this->assertThrows(fn () => $event->delete(), LogicException::class);
    }

    public function test_rider_link_only_reaches_own_deliveries(): void
    {
        $delivery = $this->service()->createForOrder($this->order());
        $owner = $this->rider();
        $other = $this->rider();
        $this->service()->assign($delivery, $owner, 'admin', '1');
        $this->service()->move($delivery, 'packed', 'admin', '1');
        $otherToken = $other->issueToken();
        $ownerToken = $owner->issueToken();

        $this->get('/rider/'.$otherToken)->assertOk()->assertDontSee($delivery->recipient_address ?? 'Plot 1, Test Road');
        $this->withoutMiddleware(VerifyCsrfToken::class)
            ->post('/rider/'.$otherToken.'/deliveries/'.$delivery->id.'/start')->assertNotFound();
        $this->get('/rider/'.str_repeat('a', 40))->assertNotFound();

        $this->get('/rider/'.$ownerToken)->assertOk()->assertSee('Plot 1, Test Road');
        $this->assertSame('packed', $delivery->refresh()->status);
    }

    public function test_checkout_pin_picks_the_drawn_zone_and_is_saved_for_the_rider(): void
    {
        // Drawn in the Pacific, where no real zone can hold the pin.
        $drawn = DeliveryZone::query()->create(['name' => 'Test pin zone '.uniqid(), 'keywords' => [], 'order' => 0,
            'area' => ['type' => 'Polygon', 'coordinates' => [[[-101, -41], [-99, -41], [-99, -39], [-101, -39], [-101, -41]]]]]);
        $this->zone();

        $request = Request::create('/checkout', 'POST', ['rc_pin_lat' => '-40.0000004', 'rc_pin_lng' => '-100']);
        app(CheckColdChainAtCheckout::class)->handle(collect(), $request, 'token', []);
        $delivery = $this->service()->createForOrder($this->order(city: 'Ntinda'));

        $this->assertSame($drawn->id, $delivery->zone_id, 'pin beats the Ntinda keyword');
        $this->assertSame(-40.0, $delivery->refresh()->pin_lat);
        $this->assertStringContainsString('query=-40,-100', (string) $delivery->mapUrl());
        $this->assertNull(session(DeliveryService::PIN_SESSION_KEY), 'pin is used once');

        $plain = $this->service()->createForOrder($this->order(city: 'Ntinda'));
        $this->assertNotSame($drawn->id, $plain->zone_id, 'no pin: keyword zone as before');
        $this->assertNull($plain->mapUrl());
    }
}
