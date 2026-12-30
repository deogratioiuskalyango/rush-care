# Rush Care — Architecture

Keep it boring. One Laravel app, one MySQL database, one plugin holding the product, one pure-PHP domain layer holding the rules and their tests. Why Laravel and not the pack's Next.js stack: `docs/decisions/ADR-001-laravel-botble-stack.md`. Growth rule (kept from IRON): start simple, measure, add the smallest fix (`docs/legacy-iron/FUTURE_ARCHITECTURE.md`).

## Stack

| Part | Choice | Why |
|---|---|---|
| Framework | Laravel 13, PHP 8.3+ (8.4 in CI), Botble CMS core | Existing code base and hosting; admin auth, ACL, tables, forms, settings already built |
| Product code | Botble plugin `platform/plugins/rush-care` (`Botble\RushCare\`) | One place; removable; doesn't mix with CMS code |
| Domain logic | `src/Domain/`: pure PHP, no I/O, no facades | Money, stock ledger, FEFO, expiry, pack units, drug-class rules, cash count, summary. Unit-tested in milliseconds |
| Database | MySQL 8, InnoDB, utf8mb4; tables prefixed `rc_` | Existing; runs on Ugandan hosts |
| Tenancy | `shop_id`/`org_id` + `BelongsToShop` global scope + `EnsureShopMember` middleware + policies | Stands in for Postgres RLS (see "Tenancy") |
| Owner / pharmacist / admin UI | Botble admin shell with Rush Care screens (Blade + Botble tables/forms), built mobile-first | Reuses auth, ACL and the admin layout |
| Counter (attendants) | `/counter` PWA: own minimal Blade layout, vanilla ES modules, Dexie (IndexedDB), service worker | Works offline on a 2 GB Android phone; no Botble admin JS |
| Device auth | Sanctum token bound to an `rc_devices` row (abilities `sync:push`, `sync:pull`) | Revoking the device kills the token |
| Validation | FormRequest classes at every route | Trust boundary |
| Jobs | Laravel scheduler + `database` queue; host cron runs `schedule:run` every minute | No Redis needed at this size |
| PDF / CSV / Excel | barryvdh/laravel-dompdf, spatie/simple-excel, maatwebsite/excel (already in `composer.lock`) | No new dependencies |
| Messaging | `MessagingProvider`: `log` (dev), WhatsApp Cloud API (templates), SMS (Africa's Talking) | Swap without touching features |
| Payments | `PaymentProvider`: `manual` (dev), Pesapal (reuse the existing `pesapal` plugin's API client) | Licensed aggregator; never hold funds |
| Tests | PHPUnit 12 (Unit: domain, Feature: HTTP + DB), `node --test` (counter JS), Playwright (critical flows at 390 px) | |
| Quality | Pint, Larastan, `composer audit` | Already in require-dev |
| Hosting | PHP 8.3+/MySQL 8 host; Ugandan host preferred (COMPLIANCE.md) | Data residency |
| Errors | Laravel log; Sentry optional | |

Pin exact versions for anything new (Dexie, Playwright) in `package.json`. Check the current Laravel 13, Sanctum, Dexie and Playwright docs before writing setup code.

## Repo layout

```
platform/plugins/rush-care/
  plugin.json  composer.json  phpunit.xml
  config/permissions.php            Botble permission flags (rush-care.*)
  config/rush-care.php              providers, expiry warn days, PIN lockout, sync interval
  database/migrations/              rc_* tables only
  database/seeders/                 master list (NEEDS PHARMACIST REVIEW), demo shop
  routes/web.php                    admin + owner screens (prefix admin/rush-care)
  routes/counter.php                /counter shell + offline page
  routes/api.php                    /api/rush-care/v1/sync/{push,pull}, device registration
  src/Domain/                       pure rules (see below)
  src/Models/                       Eloquent models; Concerns/BelongsToShop, Concerns/AppendOnly
  src/Support/ShopContext.php       current shop + role; system() for jobs
  src/Services/                     glue: domain + DB (StockService, SaleIngestService, SummaryService, RecallService)
  src/Http/Controllers/{Admin,Owner,Counter,Api}/
  src/Http/Requests/                FormRequests
  src/Http/Middleware/              EnsureShopMember, EnsureDeviceActive, TenantConsoleOnly
  src/Policies/
  src/Contracts/                    MessagingProvider, PaymentProvider
  src/Integrations/{Messaging,Payments}/   Log, WhatsApp, AfricasTalking, Manual, Pesapal
  src/Jobs/                         SendEveningSummaries, NotifyRecall
  src/Tables/                       Botble data tables
  src/Providers/RushCareServiceProvider.php
  resources/views/{admin,owner,counter,exports}/
  resources/counter/                PWA source: app.js, db.js (Dexie), outbox.js, sync.js, rules.js, uuid7.js, pin.js, money.js, i18n.js
  resources/css/tokens.css          design tokens (docs/DESIGN.md)
  resources/lang/en/
  tests/Unit/Domain/  tests/Feature/  tests/js/  tests/fixtures/rules/*.json
public/counter-sw.js  public/counter.webmanifest   (service worker at a path that scopes /counter)
tests/e2e/                           Playwright specs
docs/                                PRD, ARCHITECTURE, PHASES, DESIGN, COMPLIANCE, HUMAN-TASKS, INTERVIEWS, decisions/
```

### `src/Domain` (no I/O)

| Class | Job |
|---|---|
| `Money` | Integer UGX value object; `format()` → "UGX 12,500"; add/sub/multiply by int quantity; no division without explicit rounding rule |
| `BusinessDate` | UTC instant → business date in Africa/Kampala; shop closing time; "today" windows |
| `PackUnits` | Packs/strips ↔ base units; rejects non-integer results |
| `StockLedger` | On-hand per batch from movements; oversold detection |
| `Fefo` | Pick batches by nearest non-expired expiry, skipping blocked ones; split across batches |
| `ExpiryBuckets` | Expired / ≤30 / ≤60 / ≤90 days with value at cost; per-shop warn days |
| `DrugClassPolicy` | Can this outlet stock/sell this class? Needs prescription? Needs controlled register? `UNCLASSIFIED` blocked in drug shops |
| `SaleRules` | Validates a sale draft: blocked batches, discount limit by role, payment total = sale total, change due |
| `CashCount` | Expected cash = cash payments − change given; variance |
| `EveningSummary` | Builds the summary payload from plain arrays (sales, payments, voids, discounts, stock, expiry, credit, antimicrobial, oversold, last sync) |
| `PinPolicy` | Lockout after 5 wrong tries for 5 minutes |

Every class has unit tests. Edge cases from the pack are mandatory: expired today, zero stock, mixed packs, 7-digit totals, sale crossing midnight Kampala time.

## Data model (MySQL)

All business tables carry `shop_id` (or `org_id`) and use the `BelongsToShop` scope. IDs are UUID v7 (`char(36)`; Laravel `HasUuids`). Event rows use the id the device created. Money columns are `bigInteger` UGX. Quantities are `integer` base units. Timestamps are UTC `timestamp`s; the business date is computed in Africa/Kampala.

- `rc_orgs` (id, name, owner_user_id → `users.id`) · `rc_shops` (id, org_id, name, outlet_type `drug_shop|retail_pharmacy`, nda_licence_no, district, closing_time, expiry_warn_days json, timezone default `Africa/Kampala`)
- `rc_memberships` (user_id, shop_id, role `owner|pharmacist|admin`). Attendants aren't users.
- `rc_devices` (id, shop_id, label, registered_by, token_id → `personal_access_tokens`, last_seen_at, revoked_at) · `rc_staff` (id, shop_id, name, role `attendant|pharmacist|owner`, pin_hash, pin_salt, pin_iterations, discount_limit_ugx, active)
- `rc_products` master (id, name, generic_name, strength, form, drug_class `A|B1|B2|C|EXEMPT|NON_MEDICINE|UNCLASSIFIED`, is_antimicrobial, base_unit, reviewed_by, reviewed_at, updated_at)
- `rc_pack_units` (product_id, name, base_units), e.g. box = 100 tablets
- `rc_shop_products` (shop_id, product_id nullable, local_name for NON_MEDICINE shop-only items, price_per_base_unit_ugx, pack prices json, reorder_level, active)
- `rc_suppliers` · `rc_batches` (id, shop_id, product_id, batch_no, expiry_date, unit_cost_ugx, supplier_id, blocked_reason nullable, recall_id nullable)
- `rc_stock_movements` **append-only** (id from client, shop_id, batch_id, qty_base_units signed, kind `receive|sale|return|adjust|expire|recall|void`, ref_type, ref_id, reason_code, staff_id, device_id, occurred_at, synced_at, flags json e.g. `oversold`)
- `rc_sales` **append-only** (id, shop_id, staff_id, device_id, occurred_at, business_date, total_ugx, discount_ugx, discount_reason, customer_id nullable, prescription_id nullable, flags json) · `rc_sale_lines` (sale_id, product_id, batch_id, qty_base_units, unit_price_ugx, line_total_ugx) · `rc_payments` (sale_id, method `cash|mtn_momo|airtel_money|credit`, amount_ugx, tendered_ugx, change_ugx, reference)
- `rc_sale_voids` **append-only** (id, sale_id unique, reason, staff_id, approved_by, occurred_at). A sale's status is derived: voided if a void row exists. The void also writes reversing `void` stock movements.
- `rc_customers` (shop_id, name, phone, consent_sms_at, erased_at) · `rc_credit_entries` (customer_id, sale_id, amount_ugx, due_date) · `rc_credit_repayments` (append-only)
- `rc_prescriptions` (shop_id, sale_id, prescriber_name, prescriber_facility, patient_name, issued_on, photo_path on the private disk, encrypted) · controlled drugs register = a query over Class A movements, not a table
- `rc_recalls` (id, product_id, batch_nos json, source_url, issued_on, entered_by)
- `rc_cash_counts` (shop_id, staff_id, business_date, counted_ugx, expected_ugx, variance_ugx)
- `rc_daily_summaries` (shop_id, business_date unique per shop, payload json, sent_via, sent_at, status)
- `rc_audit_log` **append-only** (shop_id, actor_type `user|staff|system`, actor_id, action, subject_type, subject_id, before json, after json, occurred_at)
- `rc_subscriptions` (shop_id, plan, status, paid_until, grace_until) · `rc_invoices`
- `rc_consents` (subject_type, subject_id, purpose, granted_at, revoked_at)
- `rc_sync_cursors` / `rc_sync_rejections` (device_id, event_id, reason, payload json) for support

### Append-only enforcement

1. `AppendOnly` model trait: `updating` and `deleting` throw `AppendOnlyViolation`. Test per model.
2. Migration adds MySQL `BEFORE UPDATE` / `BEFORE DELETE` triggers that `SIGNAL` an error, where the host allows triggers. `shortcut: shared hosts with binary logging may refuse CREATE TRIGGER without SUPER; then the model trait is the only guard. Upgrade: VPS or log_bin_trust_function_creators.`
3. Code review checks for `->update(` / `->delete(` / raw `UPDATE` on these tables.

## Tenancy (stands in for RLS)

- `ShopContext` holds the current shop id and role. Middleware sets it from the session (owner/pharmacist picking a shop) or from the device token (counter).
- `BelongsToShop` global scope adds `where shop_id = ?`. **With no context set, it adds `where 1 = 0`** (fails closed). Creating a model fills `shop_id` from the context and refuses a different one.
- `ShopContext::system()` lets the scheduler and jobs read across shops. It is only allowed in console context, and the code checks that.
- Admin role (Rush Care staff) gets cross-shop read through explicit admin controllers, never by switching the scope off in shared code.
- Owners and pharmacists are Botble ACL users with `rush-care.*` permissions only. `TenantConsoleOnly` middleware redirects them away from CMS pages, using IRON's `RedirectToRoleConsole` pattern.
- **Isolation suite** (`tests/Feature/Tenancy/`): two orgs, two shops. For every model and every route, user A gets 404/403 on shop B's data. The suite also covers device tokens across shops. This suite is part of every exit gate.

## Offline sync

- The counter keeps a Dexie copy of: its shop's products, pack units, prices, batches with on-hand quantities and blocked reasons, recalls, staff (name, role, PIN hash/salt/iterations, discount limit), customers (name, phone).
- Everything the counter creates (sales, sale lines, payments, voids, movements, cash counts, credit entries, customers) is an **event with a client-generated UUID v7**. The event and an `outbox` row are written in one Dexie transaction.
- `POST /api/rush-care/v1/sync/push`: batch of ≤ 200 events. The server validates each with FormRequest + `src/Domain`, inserts idempotently (`insertOrIgnore` keyed on id) in a DB transaction per event, and returns `accepted[]` and `flagged[]` with reasons. A completed sale is accepted even if it oversells or breaks a rule; it is stored with `flags` and shown to the owner. Only malformed events (bad schema, wrong shop, revoked device) are rejected. Those are logged to `rc_sync_rejections`.
- `GET /api/rush-care/v1/sync/pull?since=<cursor>`: changed catalog, prices, batches (with on-hand), recalls, staff, customers since the cursor (`updated_at` + id tie-break).
- Stock can go negative after offline sales (the medicine has physically left). The server flags `oversold`.
- Blocking rules (expired batch, recalled batch, Class A/B or UNCLASSIFIED in a drug shop, prescription missing for A/B1 in a pharmacy) run on the device at sale time (`resources/counter/rules.js`) and again on the server (`src/Domain`). **Parity:** `tests/fixtures/rules/*.json` holds input → expected-decision vectors. PHPUnit and `node --test` both run them. A rule change without a vector change fails review.
- Catalog and price edits are owner/admin only; last write wins by `updated_at`.
- Sync runs on reconnect, every 60 s while online, and on app focus. The UI shows "Last synced 14:32" and the number of unsent items.
- PINs: PBKDF2-SHA256 through WebCrypto (built in, no dependency), per-staff salt, iteration count stored with the hash. Start at 100,000 iterations and tune on the test phone so a check stays under 300 ms. The server stores the same hash so devices can download it. 5 wrong tries → 5-minute lockout (`PinPolicy`, mirrored in JS).

## Auth and roles

- Owners, pharmacists, Rush Care admins: Botble ACL users (email + password). Port IRON's new-device email code and idle sign-out (`LoginSecurityService`) in Phase 5. Rate-limit login.
- Attendants have no accounts. The owner registers a device: the admin screen shows a one-time code, the counter exchanges it for a Sanctum token. Attendants switch user on that device with a 4–6 digit PIN.
- Device revocation deletes the Sanctum token and sets `revoked_at`; the next sync gets 401 and the counter shows "This phone was removed from the shop. Ask the owner."
- Roles: owner (everything in their org), pharmacist (stock, prescriptions, controlled register, no billing), attendant (sell, see stock levels, no costs or profit by default), admin (Rush Care staff: master list, recalls, shops, billing).

## Evening summary job

The scheduler runs `SendEveningSummaries` every 15 minutes. For each shop whose closing time has passed and that has no summary for today's business date, it builds `EveningSummary` from synced data, sends it through the messaging provider (WhatsApp template, then SMS fallback) and stores it in `rc_daily_summaries`. Sends are idempotent: unique on (shop_id, business_date). If the counter hasn't synced since 15:00 Kampala time, the message says so.

## Files

Prescription photos and exports go on the private disk (`Storage::disk('local')`), encrypted at rest, served only through a controller that checks the policy and writes an audit row (IRON's private-upload pattern, see `docs/legacy-iron/architecture/decisions/`).

## Security checklist (applies to every phase)

Tenancy scope on every business model + isolation suite green · FormRequest validation at every route · CSRF on web forms, Sanctum abilities on the API · rate limits on login, device pairing and sync · no secrets in code (`.env` only, `.env.example` committed) · private disk for prescriptions · audit log for money and stock changes · `composer audit` in CI · DB backups (Botble `backup` plugin or a daily mysqldump) with a restore test · security headers kept from IRON (HSTS, nosniff, frame-ancestors).
