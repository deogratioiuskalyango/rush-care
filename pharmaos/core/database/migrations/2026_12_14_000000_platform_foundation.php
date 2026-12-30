<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Grants and helper functions every PharmaOS table relies on. Run as pharmaos_owner.
 */
return new class extends Migration
{
    public function up(): void
    {
        $app = config('database.connections.pgsql.username');

        // The runtime role gets DML on everything the owner creates (now and later), never DDL.
        DB::unprepared(<<<SQL
            GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO {$app};
            GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO {$app};
            ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO {$app};
            ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO {$app};

            -- Current tenant, or NULL. NULLIF because a reset setting reads back as '' not NULL.
            CREATE OR REPLACE FUNCTION app_current_org() RETURNS uuid
              LANGUAGE sql STABLE AS \$\$ SELECT NULLIF(current_setting('app.org_id', true), '')::uuid \$\$;

            CREATE OR REPLACE FUNCTION app_current_user() RETURNS uuid
              LANGUAGE sql STABLE AS \$\$ SELECT NULLIF(current_setting('app.user_id', true), '')::uuid \$\$;

            -- Append-only guard for ledgers, audit and signatures.
            CREATE OR REPLACE FUNCTION app_block_mutation() RETURNS trigger
              LANGUAGE plpgsql AS \$\$
              BEGIN
                RAISE EXCEPTION 'append-only table %: % is not allowed; write a correcting row instead', TG_TABLE_NAME, TG_OP
                  USING ERRCODE = 'insufficient_privilege';
              END \$\$;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP FUNCTION IF EXISTS app_block_mutation(); DROP FUNCTION IF EXISTS app_current_user(); DROP FUNCTION IF EXISTS app_current_org();');
    }
};
