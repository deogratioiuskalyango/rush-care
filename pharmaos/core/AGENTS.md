# PharmaOS Core — agent rules

Read `../../AGENTS.md` (repo rules) and `../../docs/pharmaos/PHASES.md` (build plan) first. Blueprint: `../../docs/pharmaos/`.

- Laravel 13 API on PostgreSQL 16. No views, no front end here (the web app is `pharmaos/web`).
- Domain rules are pure PHP in `app/Domain` (no facades, DB or HTTP) with unit tests in `tests/Unit`.
- Every tenant table has `org_id`, RLS enabled through `App\Database\Rls::protect()`. `RlsCoverageTest` fails if one is missed.
- The app connects as `pharmaos_app` (RLS applies). Migrations run as `pharmaos_owner` (`--database=pgsql_owner`). Code that must act across orgs goes through `App\Tenancy\TenantContext::system()`, never by switching connections ad hoc.
- Append-only tables use `Rls::appendOnly()`: UPDATE/DELETE are revoked and blocked by trigger.
- IDs are UUID v7 (`HasUuids`, which generates v7 in Laravel 13). Money is integer minor units + currency. Quantities are decimal strings + uom.
- Commands: `composer test`, `composer test-unit`, `composer lint`.
