<?php

namespace Botble\RushCare\Tests\Feature;

use Botble\Ecommerce\Models\Order;
use Botble\RushCare\Contracts\MessagingProvider;
use Botble\RushCare\Models\RefillReminder;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Services\RefillReminderService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/** Opt-in reorder reminders: signed form on the order page, daily send, stop link. */
class RefillRemindersTest extends FeatureTestCase
{
    private Shop $shop;

    /** @var list<array{0: string, 1: string}> */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->shop = $this->makeShop(Shop::RETAIL_PHARMACY, 'Web shop');
        config(['plugins.rush-care.rush-care.storefront.shop_id' => $this->shop->id]);
        $this->app->instance(MessagingProvider::class, new class($this->sent) implements MessagingProvider
        {
            /** @param list<array{0: string, 1: string}> $sent */
            public function __construct(private array &$sent) {}

            public function send(string $phone, string $text): void
            {
                $this->sent[] = [$phone, $text];
            }
        });
    }

    private function order(): Order
    {
        return Order::query()->create(['code' => '#R'.random_int(100000, 999999), 'amount' => 5000, 'sub_total' => 5000, 'status' => 'pending', 'is_finished' => 1]);
    }

    private function reminder(string $remindOn, array $extra = []): RefillReminder
    {
        $this->context()->set($this->shop->id, 'owner');
        $r = RefillReminder::query()->create([
            'ec_order_id' => $this->order()->id, 'phone' => '+256772000111', 'remind_on' => $remindOn,
            'consent_at' => now(), 'token' => Str::random(40), ...$extra,
        ]);
        $this->context()->clear();

        return $r;
    }

    public function test_customer_opts_in_from_the_signed_order_page_form(): void
    {
        $order = $this->order();
        $url = URL::temporarySignedRoute('rush-care.refill.store', now()->addDay(), ['order' => $order->id]);

        $this->post($url, ['days' => 30, 'phone' => '0772 123 456'])->assertSessionHasErrors('consent');
        $this->post($url, ['days' => 7, 'phone' => '0772123456', 'consent' => 1])->assertSessionHasErrors('days');
        $this->post($url, ['days' => 30, 'phone' => '0772 123 456', 'consent' => 1])->assertRedirect()->assertSessionHas('rc_refill_ok');
        $this->post($url, ['days' => 30, 'phone' => '0772 123 456', 'consent' => 1]); // double click: one row

        $this->context()->set($this->shop->id, 'owner');
        $r = RefillReminder::query()->sole();
        $this->assertSame('+256772123456', $r->phone);
        $this->assertSame(now('Africa/Kampala')->addDays(30)->toDateString(), $r->remind_on->toDateString());
        $this->assertNotNull($r->getAttribute('consent_at'));
    }

    public function test_a_tampered_order_id_is_refused(): void
    {
        $url = URL::temporarySignedRoute('rush-care.refill.store', now()->addDay(), ['order' => $this->order()->id]);
        $other = $this->order();
        $this->post(preg_replace('#refill-reminders/\d+#', 'refill-reminders/'.$other->id, $url), ['days' => 30, 'phone' => '0772123456', 'consent' => 1])->assertForbidden();
        $this->post(route('rush-care.refill.store', $other), ['days' => 30, 'phone' => '0772123456', 'consent' => 1])->assertForbidden();
    }

    public function test_daily_run_sends_due_reminders_once_and_skips_stopped_and_future(): void
    {
        $today = now('Africa/Kampala')->toDateString();
        $due = $this->reminder($today);
        $this->reminder($today, ['stopped_at' => now()]);
        $this->reminder(now('Africa/Kampala')->addDay()->toDateString());
        // Only this test's rows: the dev DB may hold others.
        DB::table('rc_refill_reminders')->where('shop_id', '!=', $this->shop->id)->whereNull('sent_at')->update(['sent_at' => now()]);

        $this->assertSame(1, $this->app->make(RefillReminderService::class)->sendDue());
        $this->assertSame(0, $this->app->make(RefillReminderService::class)->sendDue());
        $this->assertCount(1, $this->sent);
        $this->assertSame('+256772000111', $this->sent[0][0]);
        $this->assertStringContainsString(route('rush-care.refill.stop', $due->token), $this->sent[0][1]);
        $this->assertNotNull(RefillReminder::query()->find($due->id)?->sent_at);
        $this->assertSame('', RefillReminder::query()->find($due->id)?->phone); // not kept after the one message
    }

    public function test_the_stop_link_asks_first_then_stops(): void
    {
        $r = $this->reminder(now()->addDays(5)->toDateString());

        // Link previews (WhatsApp) open the GET: it must not stop anything.
        $this->get(route('rush-care.refill.stop', $r->token))->assertOk()->assertSee('Stop reminders');
        $this->assertNull(RefillReminder::query()->withoutGlobalScopes()->find($r->id)?->stopped_at);

        $this->post(route('rush-care.refill.stop.confirm', $r->token))->assertOk()->assertSee('Reminders stopped');
        $this->assertNotNull(RefillReminder::query()->withoutGlobalScopes()->find($r->id)?->stopped_at);
        $this->assertSame('', RefillReminder::query()->withoutGlobalScopes()->find($r->id)?->phone);
        $this->post(route('rush-care.refill.stop.confirm', $r->token))->assertOk()->assertSee('already stopped');
    }
}
