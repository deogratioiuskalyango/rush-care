# Rush Care — Phased production plan (Laravel edition)

How to use: the agent works top to bottom. A phase is done when its exit gate passes (see the `deo-build-workflow` skill). 🧑 marks a human task; those are listed in `docs/HUMAN-TASKS.md` and built around with stubs.

This is the DawaDesk pack's plan rewritten for Laravel 13 + Botble + MySQL (ADR-001). Scope and exit gates are the same; tasks name Laravel files and commands. Phase 0 adds one task the pack didn't need: stripping IRON Security out of the base.

Phases 0–5 are code and can run in Claude Code back to back. Phase 6 is the real-world pilot. Phases 7–8 come after the pilot proves people pay.

Standard checks (used in every gate): `composer rc:lint` · `composer rc:analyse` · `composer rc:test` (incl. the tenancy isolation suite) · `npm run rc:test-js` · `npm run prod`.

---

**Build order (changed 16 Dec 2026, see `docs/STRATEGY-MOAT.md`):** Phases 0 → 3 next, as a thin slice whose goal is the evening summary running in Rush Care Pharmacy. Then Phases 4–5. PharmaOS is paused after P1 (complete) and the storefront gets fixes only, until Phase 6 passes or 20 shops consent to share data.

## Phase 0 — Foundations

- [x] Strip IRON per `docs/MIGRATION-FROM-IRON.md`: port the listed middleware/helpers, remove IRON plugins, theme, seeders, agents; app boots, admin login works, `php artisan about` is clean
- [x] Scaffold `platform/plugins/rush-care` (plugin.json, provider, `config/permissions.php`, `config/rush-care.php`, `phpunit.xml` with Unit + Feature suites, admin menu group "Rush Care"); activate it
- [x] Toolchain: `composer rc:test|rc:test-unit|rc:lint|rc:analyse`, `npm run rc:test-js|rc:test-e2e`; Pint config; Larastan level 6 on the plugin; `.env.example` and `deploy/dev.env.example` for Rush Care (`rush_care_dev`)
- [x] Migrations: `rc_orgs`, `rc_shops`, `rc_memberships`, `rc_audit_log` (append-only); `ShopContext`, `BelongsToShop` (fails closed), `AppendOnly`, `EnsureShopMember`, `TenantConsoleOnly`, policies
- [x] Auth: owner sign-up (captcha) / sign-in on Botble ACL with the `Shop owner` role; create org and first shop (outlet type, district, closing time); owner lands on an empty Rush Care dashboard, never on CMS pages
- [x] `src/Domain/Money.php` (integer UGX, "UGX 12,500") and `BusinessDate.php` (Africa/Kampala) with unit tests; JS `money.js` with matching tests
- [x] CI (GitHub Actions `ci.yml`): PHP 8.4 + MySQL 8 service, `composer install --no-plugins`, migrate, lint, analyse, test, `node --test`, `npm run prod` on every push; update `security.yml` paths
- [x] Design: implement `resources/css/tokens.css` from `docs/DESIGN.md`; `impeccable init` → `PRODUCT.md` (repo root); `impeccable document` updates `docs/DESIGN.md` if it changes anything (🧑 Human task 18: install skills first)
- [x] `MessagingProvider` + `PaymentProvider` interfaces with `log` and `manual` implementations, chosen by `config/rush-care.php`
- [x] Counter PWA shell: `/counter` layout (no Botble admin assets), `counter.webmanifest`, service worker caching the shell, offline page; installable in Chrome Android
- [x] Rewrite `SECURITY.md` for Rush Care

**Exit gate:** CI green; a new owner can sign up, create a shop and see an empty dashboard on a 390 px screen; isolation test proves user A can't read user B's shop (model query, HTTP route and device token); `/counter` loads offline after one visit.

## Phase 1 — Medicine list and stock in

- [x] Migrations: `rc_products`, `rc_pack_units`, `rc_shop_products`, `rc_suppliers`, `rc_batches`, `rc_stock_movements` (append-only: trait + triggers where allowed)
- [x] Seeder: ~50 common Class C products + a few Class B/A examples for tests, every row `reviewed_by = null` and marked NEEDS PHARMACIST REVIEW (🧑 Human task 7)
- [x] Domain: `StockLedger`, `Fefo`, `ExpiryBuckets`, `PackUnits`, `DrugClassPolicy`, with full tests incl. edge cases (expired today, zero stock, mixed packs); first rule vectors in `tests/fixtures/rules/`
- [x] Admin screens: master list CRUD (Botble table + form), drug class and antimicrobial flag, "Needs review" filter, review stamp (who/when)
- [x] Owner/pharmacist screens: add product to shop, price per unit/strip/pack, reorder level; shop-only NON_MEDICINE items
- [x] Stock-in form: supplier, batch, expiry, quantity in packs, cost → `receive` movement via `StockService`
- [x] CSV/Excel opening-stock import (spatie/simple-excel) with a preview and row-level errors; queued job for large files
- [x] Stock list: on-hand, expiry badge, low-stock badge, value at cost; 390 px check

**Exit gate:** importing a 200-row sheet works with clear errors on bad rows; FEFO and expiry tests pass; a drug shop can't add a Class A/B or UNCLASSIFIED product (feature test).

## Phase 2 — Counter sales, offline

- [x] Device pairing: owner creates a one-time code → counter exchanges it for a Sanctum token bound to `rc_devices`; staff with PINs (PBKDF2 via WebCrypto); PIN switch screen; lockout after 5 tries (`PinPolicy` + JS mirror)
- [x] Dexie schema (pinned version); initial download of shop catalog, pack units, prices, batches, recalls, staff, customers
- [x] Counter sell screen: search (name/generic, typo-tolerant, local), quantity in unit/strip/pack, FEFO batch auto-picked, blocked items shown with the reason; `rules.js` passes all rule vectors
- [x] Payment: cash (change due), MTN MoMo / Airtel Money (reference field), credit (pick or add customer), mixed
- [x] Receipt: on-screen, share to WhatsApp (`wa.me` text link), print via the phone's print dialog (58 mm CSS)
- [x] Outbox + `POST /api/rush-care/v1/sync/push` and `GET /sync/pull`; FormRequest validation; idempotent `insertOrIgnore`; `oversold` and `rule_violation` flags; sync status pill
- [x] Voids (reason required, separate `rc_sale_voids` row + reversing movements, owner sees them); discounts (reason, per-staff limit)
  - Voids done 15 Dec 2026 (owner/pharmacist only, `/counter/sales/{id}`, `SalesAndVoidsTest`). Discounts done 15 Dec 2026: reason required, per-staff limit checked on the phone and re-checked on the server (`discount_over_limit`, `discount_without_reason` flags).
- [x] Playwright: complete a sale offline, reconnect, the sale appears on the server once (no duplicates after 3 retries)

**Phase 2 notes (15 Dec 2026):**
- Deviation: no Dexie. The counter keeps plain IndexedDB (`db.js`, ~60 lines, versioned schema) so the bundle stays dependency-free. `shortcut: plain IndexedDB, move to Dexie if queries grow past get/put/outbox`.
- Pairing: `/counter/team` (owner) makes a 6-digit code, valid 10 min, stored only as a hash. The phone opens `/counter/device`, swaps the code for a Sanctum token (`sync:pull`, `sync:push` abilities). Revoking deletes the tokens; the next sync gets 401 and the phone goes back to the pair screen, keeping unsent sales.
- `personal_access_tokens.tokenable_id` widened to a 36-char string (migration `2026_12_18_000002`) because devices have UUID ids.
- Device API routes sit outside Botble's `api` group: that group carries the storefront's "API enabled" switch, which must not stop a counter.
- Named limiters `rc-pair` (10/min per IP) and `rc-sync` (30/min per device). A bare `throttle:N` shares one IP counter across routes; found when the device page's syncs used up the pairing tries.
- Money fix: pack prices (strip, box) now flow through. The phone sends `line_total_ugx` per line, spread over FEFO batches; the server accepts it when ≤ list price and flags `price_above_list` otherwise. Before this, a box sold at its own price showed as `payment_mismatch`.
- PINs: PBKDF2-SHA256, 100,000 iterations, random 16-byte salt; hash + salt go to paired phones in `sync/pull`, checked on the phone in constant time. Lockout state is per phone (IndexedDB), 5 tries then 5 min.
- Tests: `DevicesAndStaffTest` (pairing once/expiry, cross-shop token isolation, revoke → 401, PIN hashing and weak PINs, role gates, staff/discount/credit flags, pack-price sale, limiter isolation, 100-sale offline day pushed twice → 100 sales, exact stock and totals). JS: pin vectors, `spread`, pack price, payments/credit.
- Not done: the timed 20 s repeat-sale run on a low-end Android with 4× CPU slowdown. The browser tools here can't throttle CPU. 🧑 Time it on a real phone before the pilot.

**Exit gate:** a full trading day simulated offline (100 sales) syncs correctly; repeat-item sale under 20 s in a manual timed run on a low-end Android (or Chrome device emulation with CPU 4× slowdown, noted as such).

## Phase 3 — Owner control

- [x] Audit log view: who sold, voided, discounted, adjusted, when (filter by staff/day)
- [x] Stock adjustments with reason codes (breakage, count correction, expired removal) → `adjust`/`expire` movements
- [x] Closing cash count on the counter: expected cash from `CashCount`, counted cash, variance
- [x] `Domain/EveningSummary`: payload (sales, cash expected vs counted, MoMo totals, voids/edits/discounts, low stock, expiring ≤ 90 days, credit owed, antimicrobial sales, oversold items, last sync time), with tests
- [x] `SendEveningSummaries` scheduled every 15 min; idempotent per shop/day; WhatsApp template text drafted in `docs/whatsapp-templates.md` (🧑 Human task 9: submit for approval); SMS fallback ≤ 2 segments
- [x] Owner dashboard (mobile-first): today, last 7 days, per-attendant sales, expiry list, credit list
- [x] Credit book: balances, repayments, reminder SMS only for customers with recorded consent

**Phase 3 notes (15 Dec 2026):**
- Screens: Activity (`/counter/activity`, owner/admin; sales and voids merged with `rc_audit_log`, filter by day and person), Adjust on each stock batch (`count_up`, `count_down`, `breakage`, `other` → `adjust`; `expired_removal` → `expire`; can't remove more than is on the shelf), Close day (`/counter/close`, any seller; a recount is a new row, the latest counts), Credit book (`/counter/credit`; any seller takes repayments, only owner/admin record consent and send reminders). The Today page gained cash count, sales by attendant, expiring in 90 days, credit owed and the summary phone.
- New tables: `rc_cash_counts` and `rc_credit_repayments` (append-only + triggers), `rc_daily_summaries` (unique shop + date), `rc_customers.consent_sms_at`, `rc_shops.summary_phone`.
- Deviation: no `rc_credit_entries`. Credit owed is computed from credit payments on non-voided sales minus repayments, so a void clears the debt without a second record to keep in step.
- `MessagingProvider` has one `send()`. The summary tries the WhatsApp text, then the 2-segment SMS on failure. `shortcut: one provider for both channels; split when a real WhatsApp provider is chosen (🧑 Human task 9).`
- A STOP reply doesn't withdraw consent yet: there is no inbound webhook until a provider is chosen. The owner can withdraw it on the customer page.
- Fix found on the way: `SaleIngestService` now fills optional sale fields itself (staff, discount, customer, line totals).

**Gate log (15 Dec 2026):**
- Seeded day vs hand figures: `OwnerControlTest::test_seeded_day_summary_matches_hand_calculated_figures`, passes (4 sales UGX 7,300; cash expected 4,500 = 2,000 + 2,000 + 500 repaid, voided 4,000 left out; counted 4,000 → short 500; credit owed 800).
- `php artisan schedule:test --name="rush-care:evening-summaries"` on the dev DB: ran; the log provider wrote "Rush Care: Rush Care Demo Drug Shop, 15 Dec / Sales: 6, total UGX 13,200 / …" to `storage/logs/laravel.log`. A second run found 0 shops due (sent once).
- Credit reminder refuses without consent: `OwnerControlTest::test_credit_reminder_refuses_without_consent_and_sends_with_it`, passes.

**Exit gate:** summary for a seeded day matches hand-calculated figures (test); the log provider shows the message at closing time (`php artisan schedule:test` output in the gate log); credit reminder refuses to send without consent (test).

## Phase 4 — Safety and compliance

- [x] Drug-class enforcement end to end (device + server), with tests for each outlet type (rule vectors cover every class × outlet)
- [x] Pharmacies: prescription capture for Class A and B1 sales (prescriber, facility, patient, date, optional photo on the private disk, encrypted); access logged
- [x] Controlled drugs register for Class A: running balance per product from movements; printable (dompdf)
- [x] Recalls: admin enters product + batches + source link; affected batches get `blocked_reason = recalled` and reach devices on next pull; owners notified via `NotifyRecall`
- [x] Antimicrobial prompt at sale (text from `docs/clinical-content.md`, marked NEEDS PHARMACIST REVIEW until 🧑 Human task 8 is signed off)
- [x] Record exports (PDF + CSV by date range): purchases, sales, prescriptions, controlled register, expired/destroyed stock
- [x] Data protection: `rc_consents`; customer data export and erase (erase = anonymise name/phone; ledger rows stay); privacy notice page; retention settings
- [~] Security pass: `ponytail-audit` + `composer audit` + a manual review of tenancy scope on every model; fix all high findings

**Phase 4 notes (15 Dec 2026):**
- Class × outlet: `tests/fixtures/rules/batch-rules.json` already covers all 7 classes in both outlet types (plus unknown class and outlet), run by PHP and JS. The server re-checks every synced sale and flags `rule_violation:<reason>`; it never rejects.
- Prescriptions are captured on the phone in the payment sheet (prescriber, facility, patient, date) and travel with the sale, so they work offline. A Class A/B1 sale in a pharmacy that reaches the server without one is kept and flagged `no_prescription`. Names are Laravel-encrypted columns (`rc_prescriptions`). Photos are attached afterwards from the sale page (owner/pharmacist), encrypted on the `local` disk; a new photo never deletes an earlier one. Every view of details or photo writes `prescription.view`.
- Controlled drugs register = a query over Class A movements (`Domain/ControlledRegister`), opening balance + running balance, in Records as CSV or PDF.
- Recalls: admin screen Rush Care → Recalls (`rush-care.recalls` permission). Matching batches in every shop get `blocked_reason = recalled` + `recall_id`; a recalled batch number received later arrives blocked. `NotifyRecall` messages each affected owner's summary phone (needs a queue worker in production: `QUEUE_CONNECTION=database`).
- Antimicrobial prompt: text from `docs/clinical-content.md` in the lang file, shown only when `RUSH_CARE_AMR_PROMPT_APPROVED=true` or on local/testing. 🧑 Human task 8 turns it on.
- Records page `/counter/records` (owner, pharmacist, admin): sales, stock received, prescriptions, controlled register, expired/damaged removed; CSV (streamed, formula cells neutralised) or PDF (fonts subset: ~23 KB, refused over 3,000 rows); up to a year; every download logged.
- Data protection: `rc_consents` history, customer data download (JSON) and erase (anonymise name/phone, ledger rows stay; refused while money is owed), public notice at `/counter/privacy` (DRAFT, needs a lawyer), `rush-care:retention` erases inactive settled customers, off until `RUSH_CARE_RETAIN_CUSTOMER_YEARS` is set.
- New abilities: `view-prescriptions`, `export-records` (owner, pharmacist, admin), `manage-privacy` (owner, admin).
- Deviation: no `rc_credit_entries` (see Phase 3). Prescription photos are a separate upload, not part of the offline sale (a photo in IndexedDB would eat a low-end phone's storage).

**Security pass (15 Dec 2026):**
- Tenancy: every model holding shop data uses `BelongsToShop`. Unscoped by design: `Product`, `PackUnit`, `Recall` (shared master data), `Shop`, `Org`, `Membership`, `DeviceAccessToken` (loads its owner without the scope), delivery models (storefront). New cross-shop test: another shop's owner gets 404 on the sale, photo, customer export and erase, and sees none of this shop's rows in records.
- `ponytail-review` on the Phase 4 diff: 2 findings, both fixed (PDF size at a year's range; photo replace deleted the earlier photo).
- `composer audit`: 84 advisories in 21 packages, **11 high/critical, all in shared dependencies**, not Rush Care code: laravel/framework (numeric validation DoS, fixed in 13.44.1), phpseclib (2), predis (critical, Redis cluster only; we use file cache), symfony/filesystem, http-client (3), http-kernel, yaml. Each has a patched release inside the current `composer.json` ranges. **Not fixed:** `composer update` here fails because the `laravel-shift/Purifier` VCS repository needs GitHub authentication. 🧑 Run `composer update laravel/framework phpseclib/phpseclib predis/predis symfony/filesystem symfony/http-client symfony/http-kernel symfony/yaml --with-dependencies --no-plugins` with a GitHub token, then `composer rc:test`.

**Gate log (15 Dec 2026):**
- Recalled or expired batch can't be sold: offline, `outbox.test.mjs` "recalled or expired stock never makes a sale offline" (pass); online, `SafetyAndRecordsTest` recall + expired tests: the server keeps the sale and flags `rule_violation:recalled` / `rule_violation:expired` (pass); pull delivers `blocked_reason = recalled`.
- Exports open: CSV and PDF for all five records return 200 on the dev data; a register PDF read back with `pdftotext` shows the heading, rows and footer.
- Audit: no open high findings in Rush Care code. Dependency highs wait on the composer update above.
- Checks: `rc:lint` pass, `rc:analyse` OK, `rc:test` 155 tests / 727 assertions, `rc:test-js` 64 pass, e2e 1 pass.

**Exit gate:** tests prove a recalled or expired batch can't be sold online or offline; exports open correctly; audit has no open high findings.

## Phase 5 — Pilot readiness

- [x] Onboarding: a "Set up your shop" checklist on Today instead of a separate wizard (shop details are taken at sign-up). Each step is done when the data says so (stock, staff, paired phone, a sale, summary phone); the owner finishes or hides it (`rc_shops.setup_done_at`)
- [x] Billing: `rc_subscriptions` + `rc_invoices`, 30-day trial at sign-up, UGX 50,000/month and 300,000 setup (PRD), `Domain\Billing` (paid → 14-day grace → read-only). `PesapalPaymentProvider` (API 3.0, sandbox default; same endpoints as the storefront plugin) + IPN route; payments credited once under a row lock. Read-only (`BlockWhenReadOnly`) blocks stock-in, products, import, staff, phones, adjustments, reminders; never selling, sync, voids, cash count or paying. Rush Care admin records manual payments
- [x] Admin console (Admin → Rush Care → Shops): phones, last sync (red after 24 h), sales and flagged sales over 7 days, last summary, subscription, setup state; record a payment. shortcut: rejected sync batches are only logged (they should not happen); store them if the pilot shows any
- [x] Owner login hardening: IRON's `LoginSecurityService` ported (`rc_login_challenges`, `rc_trusted_devices`): 6-digit email code on an untrusted device, 5 tries, 10 min, trusted-device cookie (hash only stored), idle sign-out after 30 min (background sync doesn't count). Sign-up trusts the device. Off by default when `APP_ENV=local`. Paired counter phones use device tokens, so neither touches the counter
- [x] Support: "Get help" in the rail and the More sheet opens `wa.me/<RUSH_CARE_SUPPORT_WHATSAPP>` with the shop name filled in; hidden until the number is set
- [x] Backups: `rush-care:backup` (nightly 01:30, 14 days kept, mode 600) and `rush-care:backup --verify` (weekly; restores into a scratch DB, compares row counts and append-only triggers, drops it). Sentry left optional (RUNBOOK §7)
- [~] `impeccable audit` + `critique` on counter and owner screens; Emil `break-ui` and `mobile-native` fixes; `humanizer` pass on all UI copy
- [~] Docs: `docs/guides/owner-quick-start.md`, `docs/guides/attendant-quick-start.md` (text; pictures still to add from real screens), `docs/RUNBOOK.md` (setup, deploy, backups/restore, key rotation, breach plan marked NEEDS LEGAL REVIEW, Pesapal go-live, monitoring)
- [~] Production deploy: `deploy/deploy.sh` rewritten for Rush Care (no IRON paths or hosts; backup first, refuses dirty tree or debug on), env vars in `.env.example`, cron and queue worker in RUNBOOK §1. Waiting on 🧑 Human tasks 5, 12, 16 (host, domain, SSL)

**Exit gate:** a fresh shop goes from sign-up to first synced sale in under 30 minutes in a dry run; restore test passes; `impeccable audit` has no P0/P1 items.

**Phase 5 notes (16 Dec 2026):**
- `ponytail-review` on the Phase 5 diff: 7 findings, all fixed. Backups used `pipefail` under `/bin/sh` (fails on Ubuntu's dash); a double-submitted manual payment credited twice; the first deploy stopped at the backup step; the restore test could drop any database named in `.env`; a failed payment request left a "waiting" invoice; the trusted-device test never exercised the cookie; a sign-up race on the subscription row.
- Two bugs caught in development: `ShopContext::system()` throws outside console, so the Pesapal IPN would have failed in production (the IPN now finds the invoice by its Pesapal tracking id, like device pairing); the sign-in code routes lacked `'permission' => false`, so Botble sent owners to /admin.
- `OwnerControlTest` summary test only passed after 15:00 Kampala (stale-sync cut-off); its clock is now pinned to 16:00. Pre-existing, not a product bug.
- Not done: `impeccable audit`/`critique`, `break-ui`, `mobile-native` and `humanizer` passes (item above); quick-start pictures; the 30-minute sign-up-to-first-sale dry run with a real phone.

**Gate log (16 Dec 2026):**
- `composer rc:lint` pass · `composer rc:analyse` no errors · phpunit 173 tests / 822 assertions OK · `npm run rc:test-js` 64 pass.
- Backup: `rush-care:backup` wrote a dump of the local dev DB (via `docker exec mysql8`). Restore test (`--verify`) passed: 9 tables matched row for row (shops, products, batches, movements, sales, lines, payments, audit log, users) and all 16 append-only triggers came back. On this container a full restore takes about 15 minutes (191 tables).
- Browser at 390 px and 1440 px: Billing, Today with the setup checklist, Admin → Shops. No horizontal overflow.
- Open for the gate: dry run (needs a phone), `impeccable audit`, production host (🧑 tasks 5, 12, 16).
- 16 Dec 2026, later: `OnboardingDryRunTest` walks sign-up → import → attendant → pair phone → token-only pull and push of a sale → summary phone → checklist "All done", through the real routes. That is the machine half of the dry run; the timed run with a real phone stays with the pilot. Audit of the Phase 5 screens (billing, sign-in code, checklist, admin console) by script and at 390 px: no unlabeled inputs, no page overflow; fixed the sign-out link on the code screen (now a 48 px button), the months error is now tied to its fieldset, and the paid-until date shrinks on small phones. Local dev: idle sign-out is off when APP_ENV=local, like the email code. Not done: `break-ui`, `mobile-native`, `humanizer` passes and the full `impeccable critique`.

## Phase 6 — Pilot 🧑 (4–6 weeks, real world)

- [ ] 🧑 10 owner interviews done (`docs/INTERVIEWS.md`), decision rule met
- [ ] 🧑 3–5 pilot shops onboarded (Rush Care Pharmacy first); attendants trained
- [ ] Weekly: review sync rejections, oversold flags, summary delivery; fix top issues
- [ ] 🧑 Week 4–6: convert to paid

**Exit gate:** PRD §7 pilot measures met, or a written decision to change course.

## Storefront (ADR-002, runs alongside Phases 0–5)

- [x] `rushcare` theme on Botble ecommerce: header with search, delivery area, cart; category nav; phone tab bar; drawer
- [x] Home: hero carousel, quick actions, categories, deals with countdown, delivery steps, pharmacist picks, prescription band, brands, blog, FAQ
- [x] Product card override with "Prescription needed" badge and add to cart; order tracking with a 4-step tracker
- [x] Public pages: CMS pages, health blog (`/health-blog`, posts, categories, tags), careers, contact (`/contact`), upload prescription, delivery fees (from shipping rules), 404/500/503
- [x] `Database\Seeders\RushCareStoreSeeder`: UGX currency, 10 categories, 31 demo products, Rx tag, Uganda shipping rules (NEEDS PHARMACIST REVIEW)
- [ ] 🧑 Pharmacist reviews products, Rx tags and prices; owner sets delivery fees, phone, WhatsApp, licence in Theme options
- [x] Home delivery (15 Dec 2026, `platform/plugins/rush-care`):
  - Tables `rc_delivery_zones`, `rc_riders`, `rc_deliveries`, `rc_delivery_events` (append-only). shortcut: no `shop_id` yet (one online shop); add with Phase 0 tenancy
  - `OrderPlacedEvent` creates one delivery per order: zone matched from the address, fee = shipping charged, cash to collect = order amount unless payment is confirmed (rechecked at hand-over)
  - Admin → Deliveries: list by status, detail with assign rider / packed / send out / not delivered (reason) / cancel / staff override with reason; "Create them" for older orders. Riders (private link per rider, switch off kills it). Delivery zones (Kampala + Wakiso starter set)
  - Rider phone page `/rider/{token}`: own deliveries only, call customer, start, 4-digit code from the customer's SMS (5 tries then locked), not delivered with reason
  - Each step updates the E-commerce shipment status, so the storefront "Track your order" page follows it; customer gets a message per step through `MessagingProvider` (log only in dev)
  - Tests: `vendor/bin/phpunit -c platform/plugins/rush-care/phpunit.xml` → 11 pass (3 unit, 8 feature on the dev DB with rollback). Dry run: order #10000002 placed → packed → out → delivered with code, tracking page shows Delivered
- [x] Delivery zones on a map (16 Dec 2026): Admin → Delivery zones lists zones beside a map (Leaflet + Geoman, MIT, admin page only, CDN with integrity hashes). Click a zone in the list or on the map to open it; draw, reshape (drag corners, add corners) or clear its area; pick a colour. Area stored as GeoJSON in `rc_delivery_zones.area` after `Domain/ZoneShape` checks it. Orders still match zones by area names: store addresses have no map position yet
- [x] Match orders to zones by map position once checkout captures a pin (or rider confirms the drop-off point). Optional "Use my location" pin at checkout; the drawn zone wins, keywords are the fallback; the rider and admin get an "Open map pin" link.
- [ ] Real SMS/WhatsApp provider behind `MessagingProvider` (Africa's Talking via `fob-sms-gateway`, WhatsApp via `notification-plus`) 🧑 accounts needed
- [x] Delivery screens' text through translation files (`resources/lang/en/delivery.php`)
- [~] Mobile money at checkout via Pesapal: plugin rewritten for Pesapal API 3.0 (token, RegisterIPN, SubmitOrderRequest, GetTransactionStatus; v2 is gone). Sandbox token verified with Pesapal's published Uganda demo keys. IPN needs a public URL (tunnel). Owner approval before live keys
- [x] Cash on delivery + Uganda-only checkout: COD order placed end to end on 23 Nov 2026 (test order #10000002)
- [x] Customer sign-in, register and account pages overridden in the theme (E-commerce's copies still carry IRON's `iron_company()` calls)
- [x] Prescription upload stored in the `rush-care` plugin (encrypted, access logged) and required at checkout for Rx items. Admin: Rush Care → Website prescriptions.
- [x] Storefront orders write `sale` stock movements once Phase 1–2 ledgers exist (PR 7, `RecordWebOrderStock`). Returned orders are not restocked: 🧑 owner decides.
- [x] Rewrite the IRON pages' content (About, Contact, etc.) for Rush Care; remove the `ironsecurity` theme in Phase 0. Theme removed; pages now About Rush Care, Privacy notice, Terms of sale, Returns and refunds (PR 8, `RushCarePagesSeeder`), drafts for lawyer review (HUMAN-TASKS #13).

## Phase 7 — Launch and growth (after paid pilots)

- [ ] Marketing site (the `rushcare` theme or a separate static site): `hallmark` or `taste-skill` (Persuade mode), real photos of pilot shops with permission, one action: "Book a demo"
- [ ] Booking: Cal.com hosted or self-hosted cal.diy for demo calls
- [ ] Local SEO: Google Business Profile; OpenSEO `local-seo` and `seo-audit`
- [ ] Launch video and animated stats: charlie947 `brand-intake` → `launch-video`, `animated-chart`; Barty-Bart `explainer-default` for a product demo
- [x] Referral: one free month for owner and referrer (16 Dec 2026: code per shop, `/signup?ref=CODE`, link and WhatsApp share on Billing; both shops get a month when the referred shop pays its first month, once)
- [ ] Support inbox: self-host Chatwoot (WhatsApp channel) when support volume needs it

## Phase 8 — Later (from PRD §6), each only with evidence

Reorder suggestions · multi-branch · supplier ordering · counter MoMo prompts · local languages · adherence reminders (consent) · anonymised availability reports for district health teams · attendant SOP assistant (Onyx or WeKnora, self-hosted) · EFRIS

---

## Working notes
(agent writes the plan for the current phase here)

### Phase 1 — the counter (started 15 Dec 2026)

Scope set by the owner's session: products and pack units, batches with expiry, stock movements, offline sales with a UUID v7 outbox, and rules that block expired, recalled and Class A/B-in-drug-shop batches, with PHP/JS rule vectors. That is Phase 1 above plus the core of Phase 2's sell flow. Phase 0 is still unticked, so task 1.2 pulls forward only what these tables need (shops with an outlet type, a fail-closed shop scope, Money). The counter signs in with the owner/pharmacist's admin session until Phase 2 adds device pairing and PINs.

- [x] 1.1 Toolchain: `composer rc:test|rc:test-unit|rc:lint|rc:analyse`, `npm run rc:test-js`; Pint and Larastan (level 6) on the plugin. Existing delivery code has 25 Larastan findings frozen in `phpstan-baseline.neon`; new code must be clean
- [x] 1.2 Shops and tenancy minimum: `rc_shops` (outlet type), `rc_memberships`; `ShopContext`, `BelongsToShop` (fails closed), `EnsureShopMember`; `Domain/Money` + `money.js`; isolation tests
- [x] 1.3 Catalog and stock tables: `rc_products`, `rc_pack_units`, `rc_shop_products`, `rc_suppliers`, `rc_batches`, `rc_stock_movements` (append-only: trait + MySQL triggers); models; demo seeder marked NEEDS PHARMACIST REVIEW
- [x] 1.4 Domain rules: `PackUnits`, `DrugClassPolicy`, `BatchRules` (expired / recalled / class in outlet), `Fefo`, `StockLedger`; vectors in `tests/fixtures/rules/`; `rules.js`, `uuid7.js` passing the same vectors
- [x] 1.5 Stock in: `StockService::receive` (batch + `receive` movement + audit), stock-in form and stock list (on hand, expiry badge, blocked reason)
- [x] 1.6 Sales ingest: `rc_sales`, `rc_sale_lines`, `rc_payments` (append-only); `SaleIngestService` (idempotent `insertOrIgnore`, `sale` movements, `oversold` / `rule_violation:*` flags, never rejects a completed sale); `POST /counter/api/sync/push`, `GET /counter/api/sync/pull`
- [x] 1.7 Counter screen: `/counter` shell (no Botble assets), sell screen (search, FEFO batch, blocked rows with reason, cart in unit/strip/pack, cash with change due, MoMo/Airtel reference), IndexedDB outbox keyed by UUID v7, sync pill, service worker; checked at 390 px and 1440 px

Phase 0 catch-up (15 Dec 2026): owner sign-up at `/signup` (captcha when the captcha plugin is set up) creates the user with the `shop-owner` role, `rc_orgs` row, first shop and owner membership, then lands on an empty **Today** page at `/counter/owner`. Deviation: owner screens live on the counter layout under `/counter`, not in Botble admin under `/admin/rush-care`, because Botble's admin pipeline redirects non-super users to its licence page. `TenantConsoleOnly` sends shop members from `/admin` to Today; `HardenResponses` ported from IRON. Decision: the storefront runs on `ecommerce` (plus optional `blog`, `contact`, `career`), so those stay even though the migration doc lists them for removal.

Not in this pass (stay unticked above): admin master-list CRUD with review stamp, CSV/Excel import, device pairing and PINs, receipts, voids, credit, discounts.

## Gate log
(agent pastes check summaries per phase here)

**Phase 0 cleanup (15 Dec 2026), not the full exit gate.** Removed 44 inactive plugins (IRON, unused store and payment gateways, unused content/integrations), the `ironsecurity` theme, `agents/iron-shift-desktop`, the IRON/Botble demo seeders and `.mcp.example.json`; details in `docs/MIGRATION-FROM-IRON.md`. After each group: `php artisan about` clean; `/`, `/admin/login`, `/signup`, `/products`, a product page, `/cart`, `/login`, `/careers` 200; signed-in admin pages (dashboard, products, orders, customers, plugins, payment methods, settings) 200. `db:seed` now runs only the Rush Care seeders and is safe to repeat (counts unchanged on a second run). Final: `composer rc:lint` pass · `rc:analyse` no errors · `rc:test` OK, 94 tests, 313 assertions · `rc:test-js` 47 pass. Added `.github/workflows/ci.yml` (not run on GitHub yet), `.env.example`, Rush Care `deploy/dev.env.example` and `SECURITY.md`. Still open for the gate: CI green on GitHub, policies, `rc:test-e2e`, admin menu group named "Rush Care" (it is still "Deliveries"), tokens/offline page/design items (POS session), device-token isolation (Phase 2).

**Phase 1 pass (15 Dec 2026), not the full exit gate.** `composer rc:lint` pass · `composer rc:analyse` no errors (25 old delivery findings baselined) · `composer rc:test` OK, 81 tests, 215 assertions · `npm run rc:test-js` 45 pass, 0 fail (same rule vectors as PHP) · counter JS 48 kB unminified, no dependencies. Browser pane: stock list and stock-in at 375 px and 1440 px; sell screen at 375 px and 1440 px; cash sale with change synced; offline MoMo sale saved to the outbox with the server stopped, synced once after restart (no duplicate row). Exit gate items still open: 200-row import, admin CRUD, "drug shop can't add Class A/B" through the product screen (the stock-in path is tested). `npm run prod` fails before and after this work: `vite-build.mjs` is not in the repo and `node_modules` is not installed. The counter JS is served as plain modules and doesn't go through that build.

## Later
(ideas deferred, with reason)

- Pack prices: the counter charges unit price × base units, so a cheaper box price isn't used. Needs pack-level sale lines; decide with the owner.
- Plain IndexedDB instead of Dexie (no dependency for three stores). Move to Dexie if Phase 2's download set grows.
- FEFO can split one strip across two batches. Fine for stock, odd on a receipt; revisit with receipts.
- Rejected sync rows (unknown batch) are only logged. Add `rc_sync_rejections` so the owner sees them.
- `sync/pull` sends a full snapshot every time. Add a cursor when a shop passes ~1,000 products.
- Counter uses the admin session and CSRF until device pairing (Phase 2) gives it a Sanctum token.
- Seeder has 5 master products, all NEEDS PHARMACIST REVIEW; the ~50-product list waits for Human task 7.

## Blocked
(what's blocking, what was tried)

## PharmaOS

ADR-003 accepted 2026-12-14. PharmaOS has its own build plan in `docs/pharmaos/PHASES.md` (P1 in progress) and code in `pharmaos/`. It doesn't replace the Rush Care phases above.

Rush Care task added for PharmaOS:
- [x] Demand bridge sender: weekly job that sends consented, aggregated sell-through per shop to PharmaOS `POST /api/v1/demand/observations` (contract: `pharmaos/core/tests/fixtures/rushcare-bridge/observations.json`), and a webhook that marks recalled batches. Needs the rush-care plugin (Phase 0+). Recall webhook: `POST /api/rush-care/v1/pharmaos/recalls`, HMAC-signed with `RUSH_CARE_PHARMAOS_WEBHOOK_SECRET`; PharmaOS's sending side is still to build.
  - [x] Sender done on branch `rushcare-storefront`: `php artisan rush-care:send-demand [--week=YYYY-MM-DD] [--dry-run]`, Monday 03:00 Kampala, off until `RUSH_CARE_PHARMAOS_URL` and `RUSH_CARE_PHARMAOS_KEY` are set. Sends completed web orders only; counter sales join when Phase 1 exists. `uom` is `unit` (packs) until pack units exist.
  - [ ] Recall webhook (marks recalled batches): `rc_batches` and the admin recall screen exist (Phase 4); the webhook from PharmaOS is not built.

**POS redesign (15 Dec 2026).** Owner picked logo blue over green, a navy rail on wide screens with bottom tabs on phones, and four features. Done: blue tokens (DESIGN.md), app shell, sell screen with barcode scan (`rc_shop_products.barcode`, set on Stock in, sent in sync pull) and held sales (on the phone), receipt (screen, WhatsApp text, 58 mm print), sales list by day with voids (`rc_sale_voids` append-only + reversing `void` movements), owner Today page (takings, yesterday, average, stock at cost, 7-day bars, best sellers, needs-attention list). Checked in the browser at 375 and 1440 px: Today, Sell (add, hold, resume, cash, receipt, WhatsApp text), Sales, sale detail, void. Sign-up was restyled but not looked at in the browser (it redirects a signed-in session). Final: `rc:lint` pass · `rc:analyse` no errors · `rc:test` OK · `rc:test-js` 47 pass. Found: `config('app.timezone')` is America/New_York because `.env` sets no `APP_TIMEZONE`; counter sales are stored in UTC, but code that writes a bare `now()` stores New York time. The new void code writes UTC on purpose. Set `APP_TIMEZONE=UTC` and check older `now()` writes (follow-up).

**Phase 0 finish (15 Dec 2026).** Admin menu group renamed "Rush Care". Policies: one role table in `src/Domain/Roles.php` (unit-tested), registered as `rc.*` gates and used by every controller and view. `resources/css/tokens.css` split out of `counter.css`; PRODUCT.md lives at the repo root (impeccable's default). Counter offline page (`/counter/offline`, cached by the service worker, shown for any counter page that can't load). `npm run rc:test-e2e`: Playwright in its own `tests/e2e` package (dev only), uses the system Chromium when present; the spec loads `/counter` offline, sells offline, syncs 4 times and checks the server has one copy. Timezone: Botble's `time_zone` setting was America/New_York (from IRON) and `config/app.php` fell back to it; default is now UTC and the env examples say so; the local dev setting was switched to UTC (older dev rows keep New York times). Decision: `npm run prod` stays out of CI. `vite-build.mjs` was never in the repo, Botble ships compiled assets in `public/vendor`, and Rush Care's counter is unbundled ES modules. Exit gate: CI green on GitHub; sign-up to empty dashboard at 390 px (OwnerSignupTest + browser); isolation by model query and HTTP route (Tenancy suite, SalesAndVoidsTest); device-token isolation waits for Phase 2 device pairing; `/counter` offline after one visit (e2e). Checks: lint pass · analyse no errors · rc:test 99 tests · rc:test-js 47 · rc:test-e2e 1 pass.

**Phase 1 finish (15 Dec 2026).** `MasterListSeeder`: 50 common items (36 medicines, 14 sundries), names, strengths, forms and pack sizes only. Deviation from the plan line: medicines are seeded **UNCLASSIFIED**, not Class C, because assigning a class here would be inventing one; a pharmacist sets the class on the master list and ticks "I checked this" (Human task 7). Until then drug shops see them greyed out. Class A/B examples are created inside the tests. Admin → Rush Care → Master list: search, "Needs check" filter, add/edit, packs as `strip=10, box=100` (`PackUnits::parseList`, unit-tested), review stamp (reviewed_by/at); changing the class or antimicrobial flag without the tick puts the product back under review. Admin changes are logged to the app log (the audit table is per shop). Counter → Products: add from the master list (class rule enforced; unclassified and pharmacy-only items disabled), shop-only items need a "this is not a medicine" tick and can't reuse a master-list name; edit price per unit and per pack, reorder level, hide from counter; every price change writes `price.change` to the audit log. Counter → Import: CSV or .xlsx (spatie/simple-excel), template download, `Domain/OpeningStockRow` checks each row (unit-tested), preview shows row errors and saves nothing, confirm saves the good rows in one transaction through `StockService::receive`. Shortcut: no queued job; files are capped at 1,000 rows and 2 MB and run in the request. Checks: lint pass · analyse no errors · rc:test 117 · Products, edit and Import checked at 390 px and 1440 px; the admin master list is covered by `CatalogAndImportTest` but not seen in a browser (the dev session is a shop member, so /admin redirects).

**Branch integration (16 Dec 2026).** Two forks after `a6c8714c` had each built Rush Care Phase 0: `pharmaos-p1`/`rushcare-phase-0` (PR 1, also carrying PharmaOS P1, the moat strategy and the agent skills) and `rushcare-storefront` (Phases 0–5). Merging PR 1 as it stood would have added a second migration creating `rc_orgs`/`rc_shops`/`rc_memberships` (fresh `migrate` fails) and duplicate controllers (`SignUpController` beside `SignupController`, which clash on case-insensitive disks). Branch `rushcare-integration` merges both: `platform/plugins/rush-care` and the theme are exactly `rushcare-storefront`; `pharmaos/`, `docs/pharmaos/`, its workflow and `.agents/skills` are exactly PR 1; PR 1's plugin removals are kept (no code used them, see MIGRATION-FROM-IRON.md); its careers migration is kept (our careers pages needed those columns and had no migration). Dropped from PR 1 as unused: root `public/counter-*` PWA files, `deploy/test-db.sh`, `phpstan-rush-care.neon`, root `pint.json`, `docs/PRODUCT.md` (root `PRODUCT.md` is the one). Checks on the merged tree: lint pass · analyse no errors · rc:test 175 tests, 850 assertions · rc:test-js 64 pass · `/`, `/products`, `/careers`, `/contact`, `/cart`, `/login`, `/signup`, `/counter/offline`, `/admin/login` return 200. From here on, work goes on `rushcare-integration` (or `main` once merged).

**Risk fixes after the merge (16 Dec 2026).** Dependencies: `composer audit` went from 1 critical (predis), about 20 high (Laravel, phpseclib, Symfony) and some medium/low to **no advisories**. Composer plugins stayed on during the update, so the kept plugins' own dependencies stayed in the lock. 25 packages left with the removed plugins (Stripe, Mollie, Razorpay, Google Analytics, Socialite, Shippo and their deps). Symfony is held at 7.4 and brick/math at 0.14 so production still runs on PHP 8.3; the only major bumps are dev-only (laravel/boost, mcp, roster). The `laravel-shift/Purifier` repository is set to `no-api`, so updates need no GitHub sign-in. SECURITY.md now says how to update without dropping packages. Checks after the update: lint pass, analyse no errors, rc:test 175 tests, rc:test-js 64, key pages 200. The dev checkout was fast-forwarded to `main`. The idle phase-0 session was told its branch is finished. RUNBOOK lists the PHP `calendar` extension.

## Gap pass (online pharmacy)

Goal: close the gaps between Rush Care's website and a good online pharmacy. Branch `rushcare-gaps`, one PR.

- [x] 1. One stock ledger. `rc_storefront_links` ties a website product to a shop product (base units per website item). Web orders become sales on the storefront shop's ledger (FEFO, method `web`); cancelling voids them. The website quantity is recomputed from sellable batches after every ledger change and every 10 minutes. Admin page "Website stock".
- [x] 2. Trust on the site: pharmacy licence, supervising pharmacist and PSU number in the footer (hidden when empty); NDA registration number on the master list and product page.
- [x] 3. Brand-to-generic search: `rc_search_synonyms`, only pharmacist-reviewed rows used; seeded pairs are unreviewed (NEEDS PHARMACIST REVIEW).
- [x] 4. Ask a pharmacist (WhatsApp link with the product named) and refill reminders (opt-in on the order page, consent stored, daily command through MessagingProvider, stop link).
- [x] 5. Cold chain: master-list flag (part of the pharmacist check), "Keep cold" on the product page, a per-zone "Keep-cold medicines can be delivered here" tick on the map editor, and a checkout check (`ecommerce_post_checkout`, before the order exists) that refuses keep-cold items unless the address matches a zone with that tick. No matching zone = refused.
- [x] 6. Checks, review, PR.

**Gap pass notes (16 Dec 2026).** Set `RUSH_CARE_STOREFRONT_SHOP_ID` to turn the stock link on; until then the website behaves as before. Botble fires its order events *before* it changes `ec_products.quantity`, so the order listener writes the ledger at once and sets the website quantity when the request ends. `web` is not in `SaleCheck::METHODS` (the list the counter may push); it lives on `StorefrontStock::METHOD`. Products with sizes/variants can't be linked (orders carry the size's id). Website prices are decimals in Botble; they are rounded to whole UGX once when a web order becomes a sale. Reorder reminders keep the phone only until the one message is sent or stopped. Search names, keep-cold flags and NDA numbers need a pharmacist (Human tasks). Not handled: order returns (`OrderReturnedEvent`) don't put stock back on the ledger. Two orders at the same moment can under-count website stock until the next 10-minute sync. Cold chain (after the map editor merged): rc:test 209 tests, 981 assertions; the checkout refusal is tested by firing the hook, not by a real checkout in the browser. Checks: lint pass · analyse no errors · rc:test 193 tests, 934 assertions (before review fixes; the 3 changed suites re-run green) · rc:test-js 64 · product page and search checked at 375 and 1440 px on a worktree server (the Ask-a-pharmacist button stays hidden while the WhatsApp number is empty; admin pages covered by feature tests, not seen in a browser: no admin password in this session).
