# PharmaOS — build phases

Work the first unfinished phase. Each task: tests for new logic, then tick, then commit (`pharmaos-p1: …`). Gate log at the end of each phase. Blueprint: `00-README.md` … `08-ROADMAP-MVP.md`. Code: `pharmaos/core` (Laravel 13 + PostgreSQL 16), `pharmaos/ai` (Python + FastAPI).

**Paused after P1 (16 Dec 2026, see `docs/STRATEGY-MOAT.md`).** PharmaOS needs Rush Care shops for its demand data, and the P1 exit check needs 50 outlets sending data. Start P2 when Rush Care Phase 6 passes its gate or 20 shops have consented to share data. Keep CI green meanwhile.

Rules carried over from Rush Care (see `AGENTS.md`):
- Money is integer minor units with a currency.
- Ledgers are append-only.
- IDs are UUID v7.
- Inserts are idempotent.
- Domain rules are pure PHP in `app/Domain` with unit tests.
- No invented clinical, regulatory or supplier facts.
- `is_demo` on operational data.

PharmaOS adds:
- PostgreSQL RLS on every tenant table.
- Hash-chained audit.
- E-signatures with meaning.
- AI recommends and never approves.

## Commands

```
cd pharmaos/core
composer install                      # here: falls back to git clones (GitHub zip downloads blocked)
bash scripts/pg-test-db.sh            # local PostgreSQL 16 test DB + app/owner roles
composer test                         # phpunit Unit + Feature (Feature needs PostgreSQL)
composer test-unit                    # domain only, no DB
composer lint                         # pint --test

cd pharmaos/ai
python -m venv .venv && . .venv/bin/activate && pip install -e '.[dev]'
pytest
uvicorn pharmaos_ai.app:app --reload
```

## P1 Foundation (months 1–3) — in progress

Exit check (from `08-ROADMAP-MVP.md`):
- 50 outlets sending data.
- Forecast WAPE measured on a holdout.
- Audit trail and e-signature tests green.
- RLS isolation tests green.

The first item is a business outcome. The software side is the ingest API and the Rush Care bridge contract.

### Working notes

- Build order:
  1. Core skeleton and the PostgreSQL/RLS harness.
  2. Tenancy and RBAC.
  3. Audit chain and e-signature.
  4. Documents.
  5. Product master.
  6. Demand ingest.

  In parallel: the AI service (forecast baselines, backtest, API), which needs no Core to test.
- RLS: the app connects as role `pharmaos_app` (not the owner, no BYPASSRLS). Each request runs `set_config('app.org_id', …, true)` inside its transaction. Policies use `current_setting('app.org_id', true)::uuid`. The owner role runs migrations only.
- Audit: `audit_events` is insert-only, by grant plus trigger. `hash = sha256(prev_hash || canonical_json(event))` per entity stream. A verifier walks the chain.
- E-signature: re-authentication (password; TOTP when MFA is on), a meaning from a fixed list, and the record hash at signing. Segregation-of-duties rules live in `app/Domain/Signing`.
- MFA: TOTP (RFC 6238) is about 40 lines in `app/Domain/Auth/Totp.php`, tested against the RFC vectors. No new dependency.
- Rush Care bridge: the Rush Care plugin doesn't exist yet (Rush Care Phase 0 isn't started). P1 ships the receiving API, a JSON contract fixture and a contract test. The sender is a Rush Care task, added to `docs/PHASES.md` under the storefront/later section.
- Command Centre (task 8) needs an LLM provider: it goes behind an `AssistantProvider` interface with a `stub` provider for dev and tests. Real provider only when the owner says so.

- PharmaAI in P1 serves `POST /v1/forecast` synchronously (≤ 500 series a call). The async `forecast/runs` + callback in `04-API.md` §7 comes when Core has a queue worker (T6+). Each result carries method, backtest WAPE/bias per candidate, assumptions and limitations, so Core can store it as a recommendation with evidence. Under 8 periods of history it refuses to forecast rather than guess.

- Permissions are code (`app/Domain/Access/PermissionMatrix.php`, transcribed from `05-ROLES-PERMISSIONS.md`), not editable tables: a permission change is change control. Role *assignments* are data (`membership_roles`, DB check constraint on the role list).
- RLS policy uses `app_current_org()` = `NULLIF(current_setting('app.org_id', true), '')::uuid`; the NULLIF matters because a reset setting reads back as '' and ''::uuid errors. Policies are not FORCEd: the owner role is the system context.
- Tests: `DatabaseTruncation` on the owner connection (not transactions), because tests use the app role and the owner role, which can't share a transaction. Migrations in tests run as owner via `DatabaseTestCase::migrateFreshUsing()`.
- Audit: hashed fields are listed in `AuditChain::FIELDS`; system writes (owner connection) are audited against the record's org with `user_id = null`. Writers on one stream are serialised by `pg_advisory_xact_lock`.
- Laravel 13's `HasUuids` already generates UUID v7; there is no `HasVersion7Uuids`.

### Tasks

- [x] T1 Core skeleton: Laravel 13 app in `pharmaos/core`, PostgreSQL config, `pharmaos_app` role, RLS test harness, CI workflow, UUID v7 helper
- [x] T2 Tenancy and access: organisations, companies, facilities, users, memberships, roles, permissions (seeded from `05-ROLES-PERMISSIONS.md`), RLS policies, Sanctum auth, TOTP MFA
- [x] T3 Audit chain (append-only, hash chain, verifier) and e-signature service with segregation-of-duties rules
- [x] T4 Document control: documents, versions, review/approve with e-signature, training acknowledgements
- [x] T5 Product master: substances, materials, products, packs, registrations (`NEEDS PHARMACIST REVIEW` flag, no seeded clinical data)
- [x] T6 Demand ingest: demand sources with consent, observations API (batch, idempotent), product mappings, Rush Care bridge contract fixture + test
- [x] T7 PharmaAI service: baseline forecasts (seasonal naive, moving average, Holt), rolling-origin backtest with WAPE and bias, FastAPI endpoints, tests
- [x] T8 Web shell (React + TS + Tailwind): login, Command Centre (read-only, cited answers via `AssistantProvider`), forecast and demand views

### Gate log

- 2026-12-15, T8 (P1 complete), run on the owner's machine (PostgreSQL 16 in Docker): `php artisan test` → 130 passed (492 assertions), 1 opt-in skipped; opt-in Core → live PharmaAI test → passed. `pint --test` → passed. `composer analyse` (Larastan level 5) → no errors. `pharmaos/web`: `tsc` → clean, `vitest` → 14 passed, `vite build` → 278 kB JS (85 kB gzip). `pytest` → 27 passed. Checked in the browser at 375 px and 1440 px against live Core + PharmaAI with `DemoSeeder` data: sign-in, Command Centre (cited answer), Demand, Forecasts; no console errors, no page overflow.

- 2026-12-14, T4–T6: `php artisan test` → 116 passed (451 assertions), 1 opt-in integration test skipped by default; run against a live `pharmaos/ai` it passed (Core → AI forecast contract). `pint --test` → passed. `pytest` → 27 passed.

- 2026-12-14, T1–T3 and T7: `php artisan test` → 57 passed (170 assertions), on PostgreSQL 16 with the app role under RLS. `pint --test` → passed. `pytest` (pharmaos/ai) → 27 passed. Not yet run: the GitHub Actions workflow (first push will run it).

- Command Centre (T8): `POST /assistant/ask`. `ContextRetriever` collects only records the user may read (permission matrix + RLS); the provider answers; `App\Domain\Assistant\CitationGuard` drops citations outside that context and withholds any answer left with none. Provider is `stub` (`PHARMAOS_ASSISTANT_PROVIDER`); a model provider only when the owner chooses one.
- Forecast input: the series ends at the last complete week (Sunday, Kampala) and starts at the first recorded sale. Found in the browser: the unfinished current week as a 0 made the naive model forecast 0, and weeks before a source started sending were counted as zero sales.
- `/me` now returns `permissions` per organisation so the web app can hide screens; the API still checks every call.
- Web (`pharmaos/web`): Vite + React 19 + TS strict + Tailwind 4 + TanStack Query, tokens from `docs/DESIGN.md`. No router (three screens). In dev Vite proxies `/api` to Core on :8001, so no CORS.
- Local dev: `sudo bash pharmaos/core/scripts/dev-machine-setup.sh` (php-pgsql, Docker group, PostgreSQL 16 container with fsync off: 24 s → 0.4 s per test truncate), then `scripts/pg-test-db.sh`, `migrate --database=pgsql_owner`, `db:seed --class=DemoSeeder --database=pgsql_owner` (local only; password from `PHARMAOS_DEMO_PASSWORD`).

### Later

- Web session token is in `sessionStorage` (shortcut). Move to Sanctum SPA cookies before the web app is used outside staff laptops.
- Larastan runs at level 5 (clean). Level 6 adds ~120 missing array-shape hints; raise it as files are touched.
- A real `AssistantProvider` (LLM) needs the owner's choice of provider and a check of where data may be processed (health data, DPPA 2019).

- Demand corrections: a resent period under a new id is refused as `duplicate_period` (first one wins). If outlets need to correct a week, add an explicit correction row type rather than updating.
- Ingest uses per-source keys (`AuthenticateDemandSource`); `04-API.md` updated. OAuth client credentials remain the plan for partner ERPs.

- Audit anchoring: the per-record chain detects edits and gaps inside a stream, but not deletion of a whole stream's newest events. Add a daily anchor (root hash over all streams, exported off-system) — P2, before GMP validation.

### Blocked
