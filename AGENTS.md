# Rush Care — agent rules (Claude Code and Codex)

Rush Care is a phone-first, offline-capable stock and sales system for Ugandan drug shops and pharmacies. It gives owners an evening summary of what happened in the shop. It also stops the shop selling expired, recalled or restricted medicines.

The product spec came from the DawaDesk pack (DawaDesk was its working name). The code base is the IRON Security Laravel 13 + Botble CMS app, which is being turned into Rush Care. The pack's Next.js + Supabase stack was replaced by Laravel + MySQL; see `docs/decisions/ADR-001-laravel-botble-stack.md`. Everything else in the pack still applies.

## Read first, every session

1. `docs/PRD.md`: what and why
2. `docs/ARCHITECTURE.md`: stack, data model, sync, tenancy, security
3. `docs/PHASES.md`: the build plan. Work the first unfinished phase.
4. `docs/DESIGN.md`: tokens, components and screens (read before any UI work)
5. `docs/COMPLIANCE.md` and `docs/HUMAN-TASKS.md`
6. Phase 0 only: `docs/MIGRATION-FROM-IRON.md` (what to keep, port and remove)
7. PharmaOS (the manufacturing/distribution platform that Rush Care feeds): `docs/pharmaos/00-README.md`. ADR-003 is accepted; PharmaOS code lives in `pharmaos/` (separate apps) and its build plan is `docs/pharmaos/PHASES.md`.

Skills to load:
- `deo-build-workflow`: how phases run
- `uganda-pharmacy-domain`: rules of the trade
- `rush-care-laravel`: how code is laid out in this repo
- `ponytail`: coding discipline
- `impeccable`: UI

If a skill isn't installed, follow its intent from these docs. Project copies of the first three are in `.claude/skills/` and `.agents/skills/`.

## Where the code goes

All product code lives in one Botble plugin: `platform/plugins/rush-care/` (namespace `Botble\RushCare\`). Domain rules live in `platform/plugins/rush-care/src/Domain/` as pure PHP: no facades, no DB, no HTTP. Tables are prefixed `rc_`. Don't add product code to `app/`, to Botble core (`platform/core`, `platform/packages`) or to other plugins.

## Commands

```
bash deploy/dev-setup.sh          # fresh checkout: .env, storage dirs, composer install --no-plugins
php artisan migrate               # local DB only
php artisan db:seed --class="Botble\RushCare\Database\Seeders\RushCareSeeder"
php artisan serve                 # http://127.0.0.1:8000  (admin at /admin, counter at /counter)
composer rc:test                  # phpunit, rush-care Unit + Feature suites
composer rc:test-unit             # domain tests only, no DB, seconds
composer rc:lint                  # pint --test on the plugin
composer rc:analyse               # larastan on the plugin
npm run rc:test-js                # node --test on counter JS (rules parity, outbox, uuid7)
npm run rc:test-e2e               # playwright at 390 px
npm run prod                      # build assets
```
Create the `rc:*` scripts in Phase 0 if they are missing. Plain `composer install` rejects the lock file here; always use `--no-plugins`. If composer is blocked by the network, check changed PHP files with `php -l`.

## Hard rules

- Money is integer UGX: `unsignedBigInteger`/`bigInteger` in MySQL, `int` in PHP, `Number.isSafeInteger` in JS. Never floats, never `decimal` for money.
- Quantities are integer base units (tablet, capsule, ml). Packs convert through `rc_pack_units`.
- `rc_stock_movements`, `rc_sales`, `rc_sale_lines`, `rc_payments`, `rc_sale_voids` and `rc_audit_log` are append-only. Corrections are new rows (adjust, void), never updates or deletes. The `AppendOnly` model trait enforces this; tests prove it.
- Every event created on a device has a client UUID v7 as its primary key. Server inserts are idempotent (`insertOrIgnore` on the id).
- A completed offline sale is never rejected by the server. Problems are flagged for the owner (`oversold`, `rule_violation`).
- Expired, recalled and outlet-forbidden (Class A/B in a drug shop) batches are blocked on the device and re-checked on the server. The PHP and JS rules share test vectors in `platform/plugins/rush-care/tests/fixtures/rules/`; both test suites must pass on them.
- Tenancy: every business table has `shop_id` (or `org_id`). Models use the `BelongsToShop` global scope; routes use `EnsureShopMember`; policies check the role. MySQL has no row-level security, so the isolation test suite stands in for it and must stay green. Only scheduled jobs may bypass the scope, and only through `ShopContext::system()`.
- Domain rules live in `src/Domain` with unit tests. Controllers, jobs and the counter call the domain; they don't re-implement rules.
- Never invent drug classes, doses or regulations. Seed data and clinical text are marked `NEEDS PHARMACIST REVIEW` until signed off.
- Messaging and payments go through the `MessagingProvider` and `PaymentProvider` interfaces. Dev uses `log` and `manual`. Never send real messages or payments unless the owner says so in the session.
- No new dependency for something a few lines can do. The repo already has dompdf, maatwebsite/excel, spatie/simple-excel and Sanctum: reuse them. Ask before adding any JS over 100 kB to the counter bundle.
- Never commit `.env`, keys, database dumps, customer data, `vendor/`, `node_modules/` or `storage/`.
- Nothing from IRON Security's live system is touched: no SSH to its server, no pushes to its repo. The old deploy workflow was removed for this reason.

## UI rules

- Operate mode: speed and clarity. One primary action per screen, targets ≥ 48 px on the counter (≥ 44 px elsewhere), large tabular numerals for money and stock. UGX is formatted "UGX 12,500".
- Design for 360–390 px first. Test with worst-case data: long names, 0 stock, 7-digit totals.
- Counter screens don't load Botble admin assets. They use the lightweight layout and the tokens in `docs/DESIGN.md`.
- Copy in plain words for an attendant: "Expired — remove from shelf", "Not allowed in a drug shop (Class B)".
- Every list has an empty state that says what to do next.
- Strings go through `trans('plugins/rush-care::...')` (PHP) or the counter's `t()` (JS), so local languages can be added later.

## Definition of done (per task)

Tests for new logic pass · `rc:lint`, `rc:analyse`, `rc:test` and the build pass · checked at 390 px if UI · PHASES.md ticked · committed.
