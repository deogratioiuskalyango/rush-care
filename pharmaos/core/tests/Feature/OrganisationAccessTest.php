<?php

namespace Tests\Feature;

use App\Models\Facility;
use Laravel\Sanctum\Sanctum;
use Tests\DatabaseTestCase;

class OrganisationAccessTest extends DatabaseTestCase
{
    public function test_tenant_routes_need_the_org_header(): void
    {
        $org = $this->makeOrg();
        Sanctum::actingAs($this->makeMember($org, ['admin']));
        $this->getJson('/api/v1/facilities')->assertStatus(400);
    }

    public function test_non_members_are_refused(): void
    {
        $mine = $this->makeOrg();
        $theirs = $this->makeOrg();
        $this->actingInOrg($this->makeMember($mine, ['admin']), $theirs)->getJson('/api/v1/facilities')->assertForbidden();
    }

    public function test_expired_memberships_are_refused(): void
    {
        $org = $this->makeOrg();
        $user = $this->makeMember($org, ['auditor'], [], ['expires_at' => now()->subDay()]);
        $this->actingInOrg($user, $org)->getJson('/api/v1/facilities')->assertForbidden();
    }

    public function test_members_see_only_their_organisations_facilities(): void
    {
        $a = $this->makeOrg();
        $b = $this->makeOrg();
        Facility::on('pgsql_owner')->create(['org_id' => $a->id, 'name' => 'A warehouse', 'kind' => 'warehouse']);
        Facility::on('pgsql_owner')->create(['org_id' => $b->id, 'name' => 'B plant', 'kind' => 'plant']);

        $this->actingInOrg($this->makeMember($a, ['warehouse_operator']), $a)->getJson('/api/v1/facilities')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'A warehouse');
    }

    public function test_only_roles_with_manage_permission_create_facilities(): void
    {
        $org = $this->makeOrg();
        $this->actingInOrg($this->makeMember($org, ['warehouse_operator']), $org)
            ->postJson('/api/v1/facilities', ['name' => 'X', 'kind' => 'warehouse'])->assertForbidden();
        $this->actingInOrg($this->makeMember($org, ['admin']), $org)
            ->postJson('/api/v1/facilities', ['name' => 'Kampala warehouse', 'kind' => 'warehouse'])
            ->assertCreated()->assertJsonPath('data.org_id', $org->id);
    }

    public function test_admin_adds_a_member_and_auditors_get_an_expiry(): void
    {
        $org = $this->makeOrg();
        $admin = $this->makeMember($org, ['admin']);
        $other = $this->makeMember($this->makeOrg(), ['planner'], ['email' => 'aud@example.test']);
        $res = $this->actingInOrg($admin, $org)->postJson('/api/v1/members', ['email' => 'aud@example.test', 'roles' => ['auditor']])->assertCreated();
        $this->assertNotNull($res->json('data.expires_at'));
        $this->actingInOrg($admin, $org)->postJson('/api/v1/members', ['email' => 'aud@example.test', 'roles' => ['superuser']])->assertStatus(422);
    }
}
