<?php

namespace Tests\Feature;

use App\Models\Membership;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\DatabaseTestCase;

class TenantIsolationTest extends DatabaseTestCase
{
    public function test_companies(): void
    {
        $this->assertTenantIsolated('companies', fn () => ['legal_name' => 'Co', 'country' => 'UG', 'created_at' => now()]);
    }

    public function test_facilities(): void
    {
        $this->assertTenantIsolated('facilities', fn () => ['name' => 'WH', 'kind' => 'warehouse', 'created_at' => now()]);
    }

    public function test_memberships(): void
    {
        $this->assertTenantIsolated('memberships', fn () => ['user_id' => $this->user()->id, 'status' => 'active']);
    }

    public function test_membership_roles(): void
    {
        $this->assertTenantIsolated('membership_roles', function (Organisation $org) {
            $m = Membership::on('pgsql_owner')->create(['org_id' => $org->id, 'user_id' => $this->user()->id]);

            return ['membership_id' => $m->id, 'role' => 'qa_officer'];
        });
    }

    private function user(): User
    {
        return User::on('pgsql_owner')->create(['name' => 'U', 'email' => Str::random(8).'@example.test', 'password' => 'x-password']);
    }
}
