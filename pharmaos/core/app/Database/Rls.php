<?php

namespace App\Database;

use Illuminate\Support\Facades\DB;

/**
 * Row-level security and append-only helpers for migrations (which run as the schema owner).
 */
final class Rls
{
    /** Rows are visible and writable only when their org column matches app_current_org(). */
    public static function protect(string $table, string $column = 'org_id'): void
    {
        DB::unprepared(<<<SQL
            ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY;
            DROP POLICY IF EXISTS tenant_isolation ON {$table};
            CREATE POLICY tenant_isolation ON {$table}
              USING ({$column} = app_current_org())
              WITH CHECK ({$column} = app_current_org());
        SQL);
    }

    /** No UPDATE or DELETE for anyone at row level (trigger), and the app role loses the privilege too. */
    public static function appendOnly(string $table): void
    {
        $app = config('database.connections.pgsql.username');
        DB::unprepared(<<<SQL
            REVOKE UPDATE, DELETE, TRUNCATE ON {$table} FROM {$app};
            DROP TRIGGER IF EXISTS {$table}_append_only ON {$table};
            CREATE TRIGGER {$table}_append_only BEFORE UPDATE OR DELETE ON {$table}
              FOR EACH ROW EXECUTE FUNCTION app_block_mutation();
        SQL);
    }
}
