<?php

namespace Botble\RushCare\Tests\Feature;

use Botble\ACL\Models\User;
use Botble\RushCare\Contracts\PaymentProvider;
use Botble\RushCare\Domain\Billing;
use Botble\RushCare\Models\Invoice;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Models\Subscription;
use Botble\RushCare\Services\BillingService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;

/** Phase 5: subscription states, read-only mode that never stops selling, payments credited once. */
class BillingTest extends FeatureTestCase
{
    private Shop $shop;

    private User $owner;

    public string $providerSays = 'pending';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->shop = $this->makeShop(Shop::DRUG_SHOP, 'Kabarole Drug Shop');
        $this->owner = $this->makeMember($this->shop, 'owner');
        $test = $this;
        $this->app->instance(PaymentProvider::class, new class($test) implements PaymentProvider
        {
            public function __construct(private BillingTest $test) {}

            public function request(int $amountUgx, string $description, string $payerPhone): array
            {
                return ['reference' => 'ref-'.$amountUgx.'-'.uniqid(), 'redirect_url' => null];
            }

            public function status(string $reference): string
            {
                return $this->test->providerSays;
            }
        });
    }

    private function paidUntil(string $date): void
    {
        $billing = app(BillingService::class);
        $billing->subscription($this->shop);
        Subscription::query()->withoutGlobalScopes()->where('shop_id', $this->shop->id)->update(['paid_until' => $date]);
    }

    public function test_new_shop_gets_a_trial_and_is_active(): void
    {
        $status = app(BillingService::class)->status($this->shop);
        $this->assertSame('active', $status['state']);
        $this->assertSame(BillingService::prices()['trial_days'], $status['days_left']);
    }

    public function test_read_only_blocks_changes_but_not_selling(): void
    {
        $this->paidUntil(now()->subDays(40)->toDateString());
        $this->assertTrue(app(BillingService::class)->isReadOnly($this->shop));

        $this->actingAs($this->owner)->post(route('rush-care.counter.products.store'), ['name' => 'X'])
            ->assertRedirect(route('rush-care.counter.billing'));
        $this->actingAs($this->owner)->postJson(route('rush-care.counter.products.store'), ['name' => 'X'])->assertStatus(402);

        // Selling, syncing and the billing page stay open.
        $this->actingAs($this->owner)->get(route('rush-care.counter.sell'))->assertOk();
        $this->actingAs($this->owner)->postJson(route('rush-care.counter.sync.push'), ['sales' => []])->assertOk();
        $this->actingAs($this->owner)->get(route('rush-care.counter.billing'))->assertOk()->assertSee('Read-only until you pay');
    }

    public function test_grace_shows_banner_and_still_allows_changes(): void
    {
        $this->paidUntil(now()->subDays(3)->toDateString());
        $this->actingAs($this->owner)->get(route('rush-care.counter.owner'))->assertOk()->assertSee('Payment overdue');
        $this->assertFalse(app(BillingService::class)->isReadOnly($this->shop));
    }

    public function test_payment_is_credited_once_even_if_checked_twice(): void
    {
        $this->paidUntil(now()->addDays(5)->toDateString());
        $this->actingAs($this->owner)->post(route('rush-care.counter.billing.pay'), ['months' => 3, 'phone' => '0772123456'])
            ->assertRedirect(route('rush-care.counter.billing'));
        $invoice = Invoice::query()->withoutGlobalScopes()->where('shop_id', $this->shop->id)->firstOrFail();
        $this->assertSame(150000, $invoice->amount_ugx);
        $this->assertSame('pending', $invoice->status);

        $this->providerSays = 'paid';
        $billing = app(BillingService::class);
        $billing->check($invoice);
        $billing->check($invoice->refresh());
        $this->get(route('rush-care.api.pesapal.ipn', ['OrderTrackingId' => $invoice->provider_ref]))->assertOk()->assertJson(['status' => 200]);

        $expected = now()->addDays(5)->addMonthsNoOverflow(3)->toDateString();
        $this->assertSame($expected, $billing->status($this->shop)['paid_until']);
        $this->assertSame(1, DB::table('rc_audit_log')->where('shop_id', $this->shop->id)->where('action', 'billing.paid')->count());
    }

    public function test_attendant_role_cannot_open_billing_and_phone_is_validated(): void
    {
        $pharmacist = $this->makeMember($this->shop, 'pharmacist');
        $this->actingAs($pharmacist)->get(route('rush-care.counter.billing'))->assertForbidden();
        $this->actingAs($this->owner)->post(route('rush-care.counter.billing.pay'), ['months' => 2, 'phone' => '12'])
            ->assertSessionHasErrors(['months', 'phone']);
    }

    public function test_provider_down_marks_the_invoice_failed_not_waiting(): void
    {
        $this->app->instance(PaymentProvider::class, new class implements PaymentProvider
        {
            public function request(int $amountUgx, string $description, string $payerPhone): array
            {
                throw new \RuntimeException('Pesapal down');
            }

            public function status(string $reference): string
            {
                return 'pending';
            }
        });
        $this->actingAs($this->owner)->post(route('rush-care.counter.billing.pay'), ['months' => 1, 'phone' => '0772123456'])->assertSessionHasErrors('phone');
        $this->assertSame('failed', Invoice::query()->withoutGlobalScopes()->where('shop_id', $this->shop->id)->value('status'));
    }

    public function test_referral_gives_both_shops_a_month_once_on_the_first_payment(): void
    {
        // 30 Dec: the new shop's trial ends 29 Jan, so its paid + free months cross February.
        // Adding them in two steps would clamp to 28 Feb and land on 28 Mar instead of 29 Mar.
        $this->travelTo(new \DateTimeImmutable('2026-12-30 12:00:00', new \DateTimeZone('Africa/Kampala')));
        $this->shop->forceFill(['referral_code' => 'KBR234'])->save();
        $billing = app(BillingService::class);
        $referrerBefore = $billing->status($this->shop)['paid_until'];

        $this->post(route('rush-care.signup.store'), [
            'name' => 'Byaruhanga Tom', 'email' => 'ref'.uniqid().'@rushcare.test', 'password' => 'Referral-pass-27', 'password_confirmation' => 'Referral-pass-27',
            'shop_name' => 'Fort Portal Road Drug Shop', 'outlet_type' => 'drug_shop', 'district' => 'Kabarole', 'closing_time' => '20:00', 'consent' => 1, 'ref' => 'kbr234',
        ])->assertRedirect(route('rush-care.counter.owner'));
        $new = Shop::query()->where('name', 'Fort Portal Road Drug Shop')->firstOrFail();
        $this->assertSame($this->shop->id, $new->getAttribute('referred_by_shop_id'));
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{6}$/', (string) $new->getAttribute('referral_code'));
        $this->assertSame($referrerBefore, $billing->status($this->shop)['paid_until'], 'signing up alone earns nothing');

        $newBefore = $billing->status($new)['paid_until'];
        $billing->recordManual($new, 'monthly', 1, 50000, (int) $this->owner->id, 'MoMo first');
        $this->assertSame(Billing::extend($newBefore, BillingService::today($new), 2), $billing->status($new)['paid_until'], 'paid month + free month');
        $this->assertSame(Billing::extend($referrerBefore, BillingService::today($this->shop), 1), $billing->status($this->shop)['paid_until']);

        // A second payment earns no second reward.
        $billing->recordManual($new, 'monthly', 1, 50000, (int) $this->owner->id, 'MoMo second');
        $this->assertSame(2, Invoice::query()->withoutGlobalScopes()->where('kind', 'referral')->whereIn('shop_id', [$new->id, $this->shop->id])->count());
    }

    public function test_ipn_with_unknown_reference_changes_nothing(): void
    {
        $this->postJson(route('rush-care.api.pesapal.ipn'), ['OrderTrackingId' => 'nope'])->assertOk()->assertJson(['status' => 500]);
    }
}
