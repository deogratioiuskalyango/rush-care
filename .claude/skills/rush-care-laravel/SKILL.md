---
name: rush-care-laravel
description: How code is written in the Rush Care repo (Laravel 13 + Botble CMS, one plugin at platform/plugins/rush-care). Use when adding or changing anything in Rush Care — migrations, models, domain rules, services, admin/owner screens, the /counter PWA, the sync API, jobs, providers or tests. Covers where files go, tenancy (BelongsToShop, ShopContext), append-only tables, UUID v7 event ids, integer UGX, rule parity between PHP and the counter JS, and the commands to verify. Not for IRON Security work.
---

# Rush Care in Laravel

Read `AGENTS.md`, `docs/ARCHITECTURE.md` and, for UI, `docs/DESIGN.md` first. This skill is the checklist for doing a change the way the repo expects.

## Where things go

| You're adding | Put it in | Notes |
|---|---|---|
| A rule (money, stock, expiry, class, FEFO, cash, summary, PIN) | `src/Domain/` | Pure PHP. No facades, `now()`, DB, config or HTTP. Pass time and data in. Unit test in `tests/Unit/Domain/` |
| A table | `database/migrations/` in the plugin, name `rc_*` | `uuid('id')->primary()`; `foreignUuid('shop_id')`; money `bigInteger(..._ugx)`; qty `integer(..._base_units)`; index what you filter on |
| A model | `src/Models/` | `use HasUuids, BelongsToShop;` add `AppendOnly` for ledger tables; `$casts` for json/dates; no business rules in models |
| DB + domain glue | `src/Services/` | A service loads rows, calls `src/Domain`, writes rows in one `DB::transaction`, writes `rc_audit_log` for money/stock changes |
| A screen (owner/pharmacist/admin) | `src/Http/Controllers/{Owner,Admin}/` + `resources/views/{owner,admin}/` | FormRequest for input, policy for access, `trans('plugins/rush-care::...')` for text |
| A counter screen | `resources/counter/*.js` + `resources/views/counter/` | No Botble admin assets; tokens from `resources/css/tokens.css`; works offline |
| An API route | `routes/api.php` → `src/Http/Controllers/Api/` | Sanctum token with ability check, `EnsureDeviceActive`, FormRequest, rate limit |
| A scheduled job | `src/Jobs/` + schedule in the service provider | Runs under `ShopContext::system()`; idempotent; uses providers, never direct HTTP |
| An outside service | `src/Integrations/{Messaging,Payments}/` behind `src/Contracts/` | Dev defaults `log` / `manual`; real providers behind config + feature flag |
| A permission | `config/permissions.php` (`rush-care.*`) | Owner roles get only `rush-care.*` |

## Tenancy, every time

- New business table → `shop_id` (or `org_id`) column + `BelongsToShop` on the model.
- New route → inside the `EnsureShopMember` group (web) or the device group (API) + a policy check.
- New model or route → add it to the isolation suite in `tests/Feature/Tenancy/`. Two shops, and shop A's user must get 404/403 on shop B's row.
- Cross-shop reads only in admin controllers (explicit) or jobs (`ShopContext::system()`, console only). Never call `withoutGlobalScope(BelongsToShop...)` in shared code.

## Ledgers and events

- `rc_stock_movements`, `rc_sales`, `rc_sale_lines`, `rc_payments`, `rc_sale_voids`, `rc_credit_repayments`, `rc_audit_log`: insert only. A correction is a new row (`adjust`, `void`). If you typed `->update(` or `->delete(` on one of these, stop.
- Device events keep the device's UUID v7. Insert with `insertOrIgnore` so a retry is a no-op. Server-created rows use `HasUuids` (v7 in Laravel 13).
- Never reject a completed sale. Store it, set `flags` (`oversold`, `rule_violation:<code>`) and show the owner.

## Money and time

- `Money` value object or plain `int` UGX. Never `float`, `round()` on money, or `decimal` columns.
- Store UTC. Compute the business date with `BusinessDate` (Africa/Kampala), passing the instant in.

## Rule parity (PHP ↔ counter JS)

The blocking rules exist twice: `src/Domain` (authority) and `resources/counter/rules.js` (offline copy). When you change a rule:
1. Add or change a vector in `tests/fixtures/rules/<rule>.json` (`{ "name", "input", "expected" }`).
2. Make the PHP test pass (`composer rc:test-unit`).
3. Make the JS test pass (`npm run rc:test-js`).
A rule change without a vector change is incomplete.

## Domain safety

Drug classes, antimicrobial flags and clinical text come from the master list and `docs/clinical-content.md`. Never invent them. New seed rows get `reviewed_by = null` and a `NEEDS PHARMACIST REVIEW` note. See the `uganda-pharmacy-domain` skill.

## Verify before saying done

```
composer rc:lint && composer rc:analyse && composer rc:test && npm run rc:test-js && npm run prod
```
For UI, also open the page at 390 px and 1440 px with worst-case data (long names, 0 stock, UGX 9,999,999). If composer can't install (network), run `php -l` on changed files and say so in the report.

## Botble notes

- Plugin boots through `src/Providers/RushCareServiceProvider.php` (`LoadAndPublishDataTrait`: `loadMigrations()`, `loadRoutes(['web','api','counter'])`, `loadAndPublishViews()`, `loadAndPublishTranslations()`, `loadAndPublishConfigurations(['permissions','rush-care'])`).
- Admin menu entries via `DashboardMenu::default()->beforeRetrieving(...)`; tables extend Botble `TableAbstract`; forms extend Botble `FormAbstract`.
- Keep Botble calls out of `src/Domain`, `src/Services`, `src/Integrations` and the counter (ADR-001 rollback path).
- Plugin tests boot the app like IRON's did: `tests/bootstrap.php` adds the PSR-4 map; Feature tests use `DatabaseTransactions` against a disposable DB, never a real one.
