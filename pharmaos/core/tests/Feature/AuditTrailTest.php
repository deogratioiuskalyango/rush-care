<?php

namespace Tests\Feature;

use App\Models\Facility;
use App\Services\Audit\AuditLogger;
use App\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\DatabaseTestCase;

class AuditTrailTest extends DatabaseTestCase
{
    public function test_api_changes_are_audited_with_the_user_and_a_valid_chain(): void
    {
        $org = $this->makeOrg();
        $admin = $this->makeMember($org, ['admin']);
        $id = $this->actingInOrg($admin, $org)->postJson('/api/v1/facilities', ['name' => 'Kampala warehouse', 'kind' => 'warehouse'])
            ->assertCreated()->json('data.id');

        $res = $this->actingInOrg($admin, $org)->getJson("/api/v1/audit-events?entity_type=facilities&entity_id={$id}")->assertOk();
        $res->assertJsonPath('data.0.action', 'created')->assertJsonPath('data.0.user_id', $admin->id)
            ->assertJsonPath('data.0.after.name', 'Kampala warehouse')
            ->assertJsonPath('integrity', ['valid' => true, 'events' => 1, 'broken_at' => null]);
    }

    public function test_updates_record_before_after_and_reason(): void
    {
        $org = $this->makeOrg();
        $user = $this->makeMember($org, ['admin']);
        $ctx = app(TenantContext::class);
        $ctx->run($org->id, function () {
            $f = Facility::create(['name' => 'Old name', 'kind' => 'warehouse']);
            app(AuditLogger::class)->withReason('Renamed after lease change', fn () => $f->update(['name' => 'New name']));
            $stream = app(AuditLogger::class)->stream('facilities', $f->id);

            $this->assertSame(['created', 'updated'], array_column($stream, 'action'));
            $this->assertSame(['name' => 'Old name'], $stream[1]['before']);
            $this->assertSame(['name' => 'New name'], $stream[1]['after']);
            $this->assertSame('Renamed after lease change', $stream[1]['reason']);
            $this->assertTrue(app(AuditLogger::class)->verify('facilities', $f->id)['valid']);
        }, $user->id);
    }

    public function test_system_writes_are_audited_without_a_user(): void
    {
        $org = $this->makeOrg();
        $f = Facility::on('pgsql_owner')->create(['org_id' => $org->id, 'name' => 'Plant', 'kind' => 'plant']);
        $row = DB::connection('pgsql_owner')->table('audit_events')->where('entity_id', $f->id)->first();
        $this->assertSame('created', $row->action);
        $this->assertNull($row->user_id);
    }

    public function test_audit_events_cannot_be_changed_even_by_the_owner(): void
    {
        $org = $this->makeOrg();
        Facility::on('pgsql_owner')->create(['org_id' => $org->id, 'name' => 'Plant', 'kind' => 'plant']);
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('append-only');
        DB::connection('pgsql_owner')->table('audit_events')->update(['reason' => 'tampered']);
    }

    public function test_audit_and_signature_tables_are_tenant_isolated(): void
    {
        $this->assertTenantIsolated('audit_events', fn () => [
            'entity_type' => 'x', 'entity_id' => (string) Str::uuid7(), 'action' => 'created', 'at' => now(),
            'prev_hash' => str_repeat('0', 64), 'hash' => hash('sha256', Str::random()),
        ], appendOnly: true);
        $this->assertTenantIsolated('e_signatures', function ($org) {
            $u = $this->makeMember($org, ['qa_officer']);

            return ['entity_type' => 'x', 'entity_id' => (string) Str::uuid7(), 'record_hash' => str_repeat('a', 64),
                'meaning' => 'approved', 'user_id' => $u->id, 'signer_name' => 'U', 'signed_at' => now(), 'auth_method' => 'password'];
        }, appendOnly: true);
    }

    public function test_reading_the_audit_trail_needs_permission(): void
    {
        $org = $this->makeOrg();
        $this->actingInOrg($this->makeMember($org, ['warehouse_operator']), $org)
            ->getJson('/api/v1/audit-events?entity_type=facilities&entity_id='.Str::uuid7())->assertForbidden();
    }
}
