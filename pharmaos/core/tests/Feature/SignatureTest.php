<?php

namespace Tests\Feature;

use App\Domain\Auth\Totp;
use App\Domain\Signing\Meaning;
use App\Models\ESignature;
use App\Models\Facility;
use App\Services\Audit\AuditLogger;
use App\Services\Signing\SignatureRefused;
use App\Services\Signing\Signer;
use App\Tenancy\TenantContext;
use Tests\DatabaseTestCase;

class SignatureTest extends DatabaseTestCase
{
    private function inOrg(callable $fn): void
    {
        $org = $this->makeOrg();
        $signer = $this->makeMember($org, ['responsible_pharmacist'], ['name' => 'Dr. Namusoke Very-Long-Surname-For-Display']);
        app(TenantContext::class)->run($org->id, function () use ($fn, $signer) {
            $fn($signer, Facility::create(['name' => 'Warehouse', 'kind' => 'warehouse']));
        }, $signer->id);
    }

    public function test_signature_binds_meaning_signer_and_record_hash(): void
    {
        $this->inOrg(function ($signer, $facility) {
            $sig = app(Signer::class)->sign($signer, $facility, Meaning::Approved, 'secret-password', comment: 'Checked');

            $this->assertSame('approved', $sig->meaning);
            $this->assertSame($signer->name, $sig->signer_name);
            $this->assertSame(Signer::recordHash($facility->fresh()), $sig->record_hash);
            $this->assertSame('password', $sig->auth_method);
            $stream = app(AuditLogger::class)->stream('facilities', $facility->id);
            $this->assertSame('signed', end($stream)['action']);
        });
    }

    public function test_wrong_password_is_refused_and_nothing_is_stored(): void
    {
        $this->inOrg(function ($signer, $facility) {
            try {
                app(Signer::class)->sign($signer, $facility, Meaning::Approved, 'wrong');
                $this->fail('signed with a wrong password');
            } catch (SignatureRefused) {
                $this->assertSame(0, ESignature::count());
            }
        });
    }

    public function test_segregation_of_duties_is_enforced(): void
    {
        $this->inOrg(function ($signer, $facility) {
            $this->expectException(SignatureRefused::class);
            $this->expectExceptionMessage('author');
            app(Signer::class)->sign($signer, $facility, Meaning::Approved, 'secret-password', conflicts: ['author' => [$signer->id]]);
        });
    }

    public function test_mfa_users_must_give_a_code(): void
    {
        $this->inOrg(function ($signer, $facility) {
            $signer->forceFill(['mfa_secret' => Totp::generateSecret(), 'mfa_enabled' => true])->save();
            try {
                app(Signer::class)->sign($signer, $facility, Meaning::Approved, 'secret-password');
                $this->fail('signed without a code');
            } catch (SignatureRefused) {
            }
            $sig = app(Signer::class)->sign($signer, $facility, Meaning::Approved, 'secret-password', Totp::code($signer->mfa_secret, time()));
            $this->assertSame('password+totp', $sig->auth_method);
        });
    }
}
