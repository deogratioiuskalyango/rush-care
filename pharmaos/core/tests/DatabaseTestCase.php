<?php

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\Support\MakesTenants;

/**
 * Feature tests against PostgreSQL. Truncation (not transactions) because tests use two
 * connections — the RLS-bound app role and the owner — which can't share one transaction.
 */
abstract class DatabaseTestCase extends TestCase
{
    use DatabaseTruncation, MakesTenants;

    protected $connectionsToTruncate = ['pgsql_owner'];

    /** Migrations always run as the schema owner. (Declared here: a trait method beats an inherited one.) */
    protected function migrateFreshUsing()
    {
        return array_merge(['--drop-views' => false, '--drop-types' => false, '--seed' => false], ['--database' => 'pgsql_owner']);
    }
}
