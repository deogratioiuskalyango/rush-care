<?php

namespace Tests\Feature;

use App\Domain\Auth\Totp;
use App\Models\User;
use Tests\DatabaseTestCase;

class AuthTest extends DatabaseTestCase
{
    private function user(array $attrs = []): User
    {
        return $this->makeMember($this->makeOrg(), ['planner'], array_merge(['email' => 'ann@example.test'], $attrs));
    }

    private function login(array $extra = [])
    {
        return $this->postJson('/api/v1/auth/login', array_merge(['email' => 'ann@example.test', 'password' => 'secret-password', 'device_name' => 'test'], $extra));
    }

    public function test_login_returns_a_token_that_works(): void
    {
        $this->user();
        $token = $this->login()->assertOk()->json('token');
        $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJsonPath('user.email', 'ann@example.test')
            ->assertJsonCount(1, 'organisations')->assertJsonPath('organisations.0.roles', ['planner']);
    }

    public function test_wrong_password_and_suspended_accounts_are_refused(): void
    {
        $this->user(['status' => 'suspended']);
        $this->login()->assertStatus(422);
        $this->login(['password' => 'wrong'])->assertStatus(422);
    }

    public function test_mfa_is_required_once_enabled(): void
    {
        $user = $this->user();
        $user->mfa_secret = Totp::generateSecret();
        $user->mfa_enabled = true;
        $user->save();

        $this->login()->assertStatus(422)->assertJsonPath('error', 'mfa_required');
        $this->login(['otp' => '000000'])->assertStatus(422);
        $this->login(['otp' => Totp::code($user->mfa_secret, time())])->assertOk();
    }

    public function test_mfa_setup_then_confirm(): void
    {
        $this->user();
        $token = $this->login()->json('token');
        $secret = $this->withToken($token)->postJson('/api/v1/auth/mfa/setup')->assertOk()->json('secret');
        $this->withToken($token)->postJson('/api/v1/auth/mfa/confirm', ['otp' => '123456'])->assertStatus(422);
        $this->withToken($token)->postJson('/api/v1/auth/mfa/confirm', ['otp' => Totp::code($secret, time())])->assertOk();
        $this->assertTrue(User::where('email', 'ann@example.test')->first()->mfa_enabled);
        $this->assertNotSame($secret, User::where('email', 'ann@example.test')->toBase()->value('mfa_secret'), 'MFA secret must be encrypted at rest');
    }

    public function test_logout_revokes_the_token(): void
    {
        $this->user();
        $token = $this->login()->json('token');
        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }
}
