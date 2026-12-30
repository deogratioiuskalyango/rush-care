<?php

namespace Tests\Feature;

use App\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\DatabaseTestCase;

/** Guards for the whole schema: stands in for "remember to add RLS" in code review. */
class RlsCoverageTest extends DatabaseTestCase
{
    public function test_every_table_with_org_id_has_rls_enabled_and_a_policy(): void
    {
        $tables = DB::connection('pgsql_owner')->select(<<<'SQL'
            select c.relname as name, c.relrowsecurity as rls,
              exists (select 1 from pg_policies p where p.schemaname = 'public' and p.tablename = c.relname) as policy
            from pg_class c join pg_namespace n on n.oid = c.relnamespace
            where n.nspname = 'public' and c.relkind = 'r'
              and exists (select 1 from information_schema.columns col
                          where col.table_schema = 'public' and col.table_name = c.relname and col.column_name = 'org_id')
        SQL);

        $this->assertNotEmpty($tables);
        foreach ($tables as $t) {
            $this->assertTrue($t->rls && $t->policy, "Table {$t->name} has org_id but no row-level security");
        }
    }

    public function test_organisations_table_is_protected_by_its_id(): void
    {
        $org = $this->makeOrg();
        $this->assertSame(0, DB::table('organisations')->where('id', $org->id)->count());
        app(TenantContext::class)->run($org->id, function () use ($org) {
            $this->assertSame([$org->id], DB::table('organisations')->pluck('id')->all());
        });
    }

    public function test_app_role_cannot_bypass_rls_or_own_tables(): void
    {
        $role = DB::selectOne('select rolsuper, rolbypassrls from pg_roles where rolname = current_user');
        $this->assertFalse($role->rolsuper);
        $this->assertFalse($role->rolbypassrls);
        $owned = DB::selectOne("select count(*) as n from pg_tables where schemaname = 'public' and tableowner = current_user");
        $this->assertSame(0, (int) $owned->n);
    }

    public function test_app_role_cannot_change_the_schema(): void
    {
        $this->expectException(QueryException::class);
        DB::statement('create table should_not_exist (id int)');
    }
}
