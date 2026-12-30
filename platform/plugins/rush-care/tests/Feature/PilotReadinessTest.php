<?php

namespace Botble\RushCare\Tests\Feature;

use Botble\ACL\Models\User;
use Botble\RushCare\Models\Invoice;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Services\BillingService;
use Botble\RushCare\Services\LoginSecurityService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/** Phase 5: setup checklist, support link, new-device sign-in code, idle sign-out, admin console. */
class PilotReadinessTest extends FeatureTestCase
{
    private Shop $shop;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        config(['mail.default' => 'array']);
        $this->shop = $this->makeShop(Shop::DRUG_SHOP, 'Rwimi Drug Shop');
        $this->owner = $this->makeMember($this->shop, 'owner');
    }

    private function lastCode(): string
    {
        $messages = app('mailer')->getSymfonyTransport()->messages();
        $this->assertNotEmpty($messages, 'no email sent');
        preg_match('/\b(\d{6})\b/', (string) $messages->last()->getOriginalMessage()->getSubject(), $m);

        return $m[1];
    }

    private function signIn(string $password = 'Pilot-pass-2027'): TestResponse
    {
        $this->owner->forceFill(['password' => $password])->save();

        return $this->post(route('access.login.post'), ['username' => $this->owner->email, 'password' => $password]);
    }

    public function test_setup_checklist_shows_until_finished(): void
    {
        $this->actingAs($this->owner)->get(route('rush-care.counter.owner'))->assertOk()
            ->assertSee('Set up your shop')->assertSee('5 steps left')->assertSee('Import stock');

        $this->actingAs($this->owner)->post(route('rush-care.counter.setup.done'))->assertRedirect(route('rush-care.counter.owner'));
        $this->actingAs($this->owner)->get(route('rush-care.counter.owner'))->assertOk()->assertDontSee('Set up your shop');
    }

    public function test_help_link_appears_only_when_a_support_number_is_set(): void
    {
        $this->actingAs($this->owner)->get(route('rush-care.counter.owner'))->assertDontSee('wa.me');
        config(['plugins.rush-care.rush-care.support_whatsapp' => '+256 700 000 001']);
        $this->actingAs($this->owner)->get(route('rush-care.counter.owner'))->assertSee('https://wa.me/256700000001?text=', false);
    }

    public function test_new_device_needs_the_emailed_code_and_can_then_be_trusted(): void
    {
        $this->signIn();
        $this->assertAuthenticatedAs($this->owner);
        $this->get(route('rush-care.counter.owner'))->assertRedirect(route('rush-care.login-code.show'));
        $this->getJson(route('rush-care.counter.sales'))->assertForbidden();

        $code = $this->lastCode();
        $this->post(route('rush-care.login-code.verify'), ['code' => $code === '000000' ? '111111' : '000000'])->assertSessionHasErrors('code');
        $this->post(route('rush-care.login-code.verify'), ['code' => $code, 'trust' => 1])
            ->assertRedirect(route('rush-care.counter.owner'))->assertCookie(LoginSecurityService::COOKIE);
        $this->get(route('rush-care.counter.owner'))->assertOk();
        $this->assertSame(1, DB::table('rc_trusted_devices')->where('user_id', $this->owner->id)->count());

        // The code works once.
        $this->assertSame(0, DB::table('rc_login_challenges')->where('user_id', $this->owner->id)->whereNull('consumed_at')->count());
    }

    public function test_five_wrong_codes_lock_the_code(): void
    {
        $this->signIn();
        $code = $this->lastCode();
        $wrong = $code === '123456' ? '654321' : '123456';
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('rush-care.login-code.verify'), ['code' => $wrong]);
        }
        $this->post(route('rush-care.login-code.verify'), ['code' => $code])->assertSessionHasErrors(['code' => trans('plugins/rush-care::auth.code.too_many')]);
    }

    public function test_trusted_device_skips_the_code(): void
    {
        $token = str_repeat('a', 64);
        DB::table('rc_trusted_devices')->insert(['user_id' => $this->owner->id, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now()]);

        $this->withCookie(LoginSecurityService::COOKIE, $token);
        $this->signIn();
        $this->get(route('rush-care.counter.owner'))->assertOk();
        $this->assertCount(0, app('mailer')->getSymfonyTransport()->messages(), 'no code is emailed to a trusted device');

        // A wrong or expired token still gets the code.
        DB::table('rc_trusted_devices')->where('user_id', $this->owner->id)->update(['expires_at' => now()->subMinute()]);
        $this->get(route('access.logout'));
        $this->assertGuest();
        $this->signIn();
        $this->get(route('rush-care.counter.owner'))->assertRedirect(route('rush-care.login-code.show'));
    }

    public function test_idle_session_is_signed_out_but_background_sync_does_not_keep_it_alive(): void
    {
        config(['plugins.rush-care.rush-care.login.idle_minutes' => 30]);
        $this->actingAs($this->owner)->withSession([LoginSecurityService::SESSION_ACTIVITY => time() - 10 * 60])
            ->getJson(route('rush-care.counter.sync.pull'));
        $this->assertLessThan(time() - 9 * 60, session(LoginSecurityService::SESSION_ACTIVITY), 'a JSON call must not count as activity');

        $this->actingAs($this->owner)->withSession([LoginSecurityService::SESSION_ACTIVITY => time() - 31 * 60])
            ->get(route('rush-care.counter.owner'))->assertRedirect(route('access.login'));
        $this->assertGuest();
    }

    public function test_admin_console_lists_shops_and_records_a_manual_payment(): void
    {
        $admin = $this->makeMember($this->makeShop(Shop::DRUG_SHOP, 'Other'), 'owner');
        $admin->forceFill(['super_user' => 1])->save();
        app(BillingService::class)->subscription($this->shop);

        $this->actingAs($admin)->get(route('rush-care.shops.index'))->assertOk()->assertSee('Rwimi Drug Shop')->assertSee('Paid');

        $before = app(BillingService::class)->status($this->shop)['paid_until'];
        $this->actingAs($admin)->post(route('rush-care.shops.payment'), [
            'shop_id' => $this->shop->id, 'kind' => 'monthly', 'months' => 2, 'amount_ugx' => 100000, 'note' => 'MoMo 12345',
        ])->assertRedirect();
        $invoice = Invoice::query()->withoutGlobalScopes()->where('shop_id', $this->shop->id)->firstOrFail();
        $this->assertSame('paid', $invoice->status);
        $this->assertSame((int) $admin->id, (int) $invoice->getAttribute('marked_paid_by'));
        $this->assertGreaterThan($before, app(BillingService::class)->status($this->shop)['paid_until']);

        // The same reference twice (a double click) credits nothing more.
        $after = app(BillingService::class)->status($this->shop)['paid_until'];
        $this->actingAs($admin)->post(route('rush-care.shops.payment'), [
            'shop_id' => $this->shop->id, 'kind' => 'monthly', 'months' => 2, 'amount_ugx' => 100000, 'note' => 'MoMo 12345',
        ])->assertSessionHas('rc_err');
        $this->assertSame($after, app(BillingService::class)->status($this->shop)['paid_until']);
        $this->assertSame(1, Invoice::query()->withoutGlobalScopes()->where('shop_id', $this->shop->id)->count());

        // A shop owner can't reach the console.
        $this->actingAs($this->owner)->get(route('rush-care.shops.index'))->assertRedirect();
    }

    public function test_sign_up_skips_the_code_and_starts_the_trial(): void
    {
        $this->post(route('rush-care.signup.store'), [
            'name' => 'Agnes Kabasomi', 'email' => 'agnes'.uniqid().'@rushcare.test', 'password' => 'Long-enough-pass-1', 'password_confirmation' => 'Long-enough-pass-1',
            'shop_name' => 'Kasese Drug Shop', 'outlet_type' => 'drug_shop', 'district' => 'Kasese', 'closing_time' => '20:00', 'consent' => 1,
        ])->assertRedirect(route('rush-care.counter.owner'));
        $this->get(route('rush-care.counter.owner'))->assertOk()->assertSee('Set up your shop');
        $shopId = DB::table('rc_shops')->where('name', 'Kasese Drug Shop')->value('id');
        $this->assertTrue(DB::table('rc_subscriptions')->where('shop_id', $shopId)->exists());
    }
}
