<?php

namespace Tests\Feature;

use App\Models\Membership;
use App\Models\Organisation;
use Tests\DatabaseTestCase;

class CreateOrganisationCommandTest extends DatabaseTestCase
{
    public function test_creates_org_admin_user_and_membership(): void
    {
        $this->artisan('pharmaos:create-org', ['name' => 'Rush Care Ltd', '--admin-email' => 'owner@example.test'])
            ->expectsOutputToContain('Organisation Rush Care Ltd created')
            ->expectsOutputToContain('One-time password')
            ->assertSuccessful();

        $org = Organisation::on('pgsql_owner')->where('name', 'Rush Care Ltd')->firstOrFail();
        $m = Membership::on('pgsql_owner')->with('roles')->where('org_id', $org->id)->firstOrFail();
        $this->assertSame(['admin'], $m->roles->pluck('role')->all());
    }

    public function test_rejects_bad_input(): void
    {
        $this->artisan('pharmaos:create-org', ['name' => 'X', '--type' => 'bank', '--admin-email' => 'a@example.test'])->assertExitCode(2);
    }
}
