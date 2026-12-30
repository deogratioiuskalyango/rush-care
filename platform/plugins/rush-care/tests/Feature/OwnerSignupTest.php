<?php

namespace Botble\RushCare\Tests\Feature;

use Botble\ACL\Models\User;
use Botble\ACL\Services\ActivateUserService;
use Botble\RushCare\Domain\BusinessDate;
use Botble\RushCare\Models\AuditLog;
use Botble\RushCare\Models\Membership;
use Botble\RushCare\Models\Org;
use Botble\RushCare\Models\Sale;
use Botble\RushCare\Models\Shop;
use Botble\RushCare\Services\OwnerSignupService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Str;

class OwnerSignupTest extends FeatureTestCase
{
    /** @return array<string, string> */
    private function form(array $over = []): array
    {
        return array_merge([
            'name' => 'Grace Atuhaire',
            'email' => uniqid('owner-').'@rushcare.test',
            'password' => 'counter-pass-1',
            'password_confirmation' => 'counter-pass-1',
            'shop_name' => 'Mpanga Drug Shop',
            'outlet_type' => Shop::DRUG_SHOP,
            'district' => 'Kabarole',
            'closing_time' => '21:00',
            'consent' => '1',
        ], $over);
    }

    public function test_signup_page_renders_with_security_headers(): void
    {
        $this->get('/signup')
            ->assertOk()
            ->assertSee('Create my shop')
            ->assertHeader('Content-Security-Policy', "frame-ancestors 'self'; base-uri 'self'; object-src 'none'")
            ->assertHeader('Permissions-Policy');
    }

    public function test_owner_signs_up_and_lands_on_an_empty_today_page(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $form = $this->form();

        $this->post('/signup', $form)->assertRedirect(route('rush-care.counter.owner'));

        $user = User::query()->where('email', $form['email'])->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertFalse($user->isSuperUser());
        $this->assertTrue($user->hasPermission('rush-care.owner'));
        $this->assertSame(OwnerSignupService::ROLE_SLUG, $user->roles()->sole()->slug);

        $org = Org::query()->where('owner_user_id', $user->id)->sole();
        $shop = Shop::query()->where('org_id', $org->id)->sole();
        $this->assertSame([Shop::DRUG_SHOP, 'Kabarole', '21:00:00'], [$shop->outlet_type, $shop->district, (string) $shop->getAttribute('closing_time')]);
        $this->assertSame('owner', Membership::query()->where('user_id', $user->id)->sole()->role);

        $this->context()->set($shop->id, 'owner');
        $this->assertSame(1, AuditLog::query()->where('action', 'shop.create')->count());

        $this->followingRedirects()->get(route('rush-care.counter.owner'))
            ->assertOk()->assertSee('No sales yet today')->assertSee('UGX 0');
    }

    public function test_bad_signups_are_refused_with_field_errors(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $taken = $this->form();
        app(OwnerSignupService::class)->register($taken);
        $this->context()->clear();

        $this->post('/signup', $this->form(['email' => $taken['email']]))->assertSessionHasErrors('email');
        $this->post('/signup', $this->form(['consent' => '']))->assertSessionHasErrors('consent');
        $this->post('/signup', $this->form(['outlet_type' => 'wholesale']))->assertSessionHasErrors('outlet_type');
        $this->post('/signup', $this->form(['password_confirmation' => 'other']))->assertSessionHasErrors('password');
        $this->post('/signup', $this->form(['closing_time' => '25:00']))->assertSessionHasErrors('closing_time');
    }

    public function test_shop_members_are_kept_out_of_cms_admin(): void
    {
        $owner = app(OwnerSignupService::class)->register($this->form());

        $this->actingAs($owner)->get('/admin')->assertRedirect(route('rush-care.counter.owner'));
        $this->actingAs($owner)->get('/admin/pages')->assertRedirect(route('rush-care.counter.owner'));
        $this->actingAs($owner)->getJson('/admin/pages')->assertForbidden();
    }

    public function test_today_page_counts_only_this_shops_sales(): void
    {
        $a = app(OwnerSignupService::class)->register($this->form(['shop_name' => 'Shop A']));
        $b = app(OwnerSignupService::class)->register($this->form(['shop_name' => 'Shop B']));
        $shopB = Membership::query()->where('user_id', $b->id)->sole()->shop_id;

        $this->context()->set($shopB, 'owner');
        Sale::query()->create([
            'id' => Str::uuid7()->toString(), 'user_id' => $b->id, 'occurred_at' => now(),
            'business_date' => BusinessDate::of(now()), 'total_ugx' => 7000, 'discount_ugx' => 0,
        ]);
        $this->context()->clear();

        $this->actingAs($a)->get(route('rush-care.counter.owner'))->assertOk()->assertSee('No sales yet today')->assertDontSee('UGX 7,000');
        $this->context()->clear();
        $this->actingAs($b)->get(route('rush-care.counter.owner'))->assertOk()->assertSee('UGX 7,000');
    }

    public function test_pharmacist_cannot_open_the_owner_page(): void
    {
        $owner = app(OwnerSignupService::class)->register($this->form());
        $membership = Membership::query()->where('user_id', $owner->id)->sole();
        $pharmacist = User::query()->forceCreate([
            'first_name' => 'Test', 'last_name' => 'Pharmacist', 'username' => uniqid('rc-ph-'),
            'email' => uniqid('rc-ph-').'@rushcare.test', 'password' => bin2hex(random_bytes(8)),
        ]);
        app(ActivateUserService::class)->activate($pharmacist);
        Membership::query()->create(['user_id' => $pharmacist->id, 'shop_id' => $membership->shop_id, 'role' => 'pharmacist']);

        $this->actingAs($pharmacist)->get(route('rush-care.counter.owner'))->assertForbidden();
    }
}
