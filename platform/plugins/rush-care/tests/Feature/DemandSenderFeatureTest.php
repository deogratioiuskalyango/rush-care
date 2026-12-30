<?php

namespace Botble\RushCare\Tests\Feature;

use Botble\Ecommerce\Models\Order;
use Botble\RushCare\Domain\Demand\WeeklyDemand;
use Botble\RushCare\Services\DemandSender;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

/** Runs against the local dev database and rolls back after each test. No real HTTP: PharmaOS is faked. */
class DemandSenderFeatureTest extends TestCase
{
    use DatabaseTransactions;

    public function createApplication()
    {
        $app = require dirname(__DIR__, 5).'/bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    private string $week;

    protected function setUp(): void
    {
        parent::setUp();
        $this->week = WeeklyDemand::lastCompleteWeek(new \DateTimeImmutable);
        config(['plugins.rush-care.rush-care.pharmaos' => ['url' => 'http://pharmaos.test', 'key' => 'ds_test']]);
        // Other completed orders in the dev DB would leak into the totals; keep only this test's.
        DB::table('ec_orders')->where('status', 'completed')->update(['status' => 'processing']);
    }

    private function sale(string $status, string $completedAt, int $qty, int $price, string $name = 'Test product A'): void
    {
        $order = Order::query()->create(['code' => '#D'.random_int(100000, 999999), 'amount' => $qty * $price, 'sub_total' => $qty * $price,
            'status' => $status, 'is_finished' => 1]);
        $order->forceFill(['completed_at' => $completedAt])->save();
        DB::table('ec_order_product')->insert(['order_id' => $order->id, 'qty' => $qty, 'price' => $price, 'product_id' => 999999,
            'product_name' => $name, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_sends_completed_sales_of_the_week_as_totals_without_customer_data(): void
    {
        $tz = config('app.timezone');
        $mon = CarbonImmutable::parse($this->week, WeeklyDemand::TZ);
        $this->sale('completed', $mon->addDays(1)->setTimezone($tz)->toDateTimeString(), 2, 5000);
        $this->sale('completed', $mon->addDays(5)->setTimezone($tz)->toDateTimeString(), 1, 6000);
        $this->sale('pending', $mon->addDays(2)->setTimezone($tz)->toDateTimeString(), 9, 5000);          // not completed
        $this->sale('completed', $mon->addDays(8)->setTimezone($tz)->toDateTimeString(), 7, 5000);        // next week
        Http::fake(['pharmaos.test/*' => Http::response(['results' => [['id' => 'x', 'status' => 'accepted']]])]);

        $s = app(DemandSender::class)->send($this->week);

        $this->assertSame(['observations' => 1, 'accepted' => 1, 'duplicate' => 0, 'refused' => []], $s);
        Http::assertSent(function (Request $r) {
            $o = $r['observations'][0];

            return $r->url() === 'http://pharmaos.test/api/v1/demand/observations' && $r->hasHeader('Authorization', 'Bearer ds_test')
                && $o['external_code'] === 'RC-PID-999999' && $o['qty_sold'] === 3 && $o['price_minor'] === 5333
                && ! str_contains(json_encode($r->data()), 'Test Customer');
        });
    }

    public function test_refuses_an_unfinished_week_and_a_missing_key(): void
    {
        Http::fake();
        $thisWeek = CarbonImmutable::now(WeeklyDemand::TZ)->startOfWeek()->toDateString();
        try {
            app(DemandSender::class)->send($thisWeek);
            $this->fail('unfinished week was sent');
        } catch (RuntimeException) {
        }
        config(['plugins.rush-care.rush-care.pharmaos.key' => null]);
        $this->expectException(RuntimeException::class);
        try {
            app(DemandSender::class)->send($this->week);
        } finally {
            Http::assertNothingSent();
        }
    }
}
