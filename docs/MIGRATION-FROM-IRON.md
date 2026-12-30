# From IRON Security to Rush Care: keep, port, remove

This is the Phase 0 inventory, written 20 Nov 2026 from the code in `rush-care-pharmacy/`. The original stays untouched at `../Iron-Security-main/` for reference. Don't delete anything outside this list without adding it here first. After each removal, the app must still boot (`php artisan about`, admin login, `composer rc:test`).

## Done already (20 Nov 2026, during setup)

- IRON `CLAUDE.md` → `docs/legacy-iron/IRON-CLAUDE.md`
- IRON docs (`BACKLOG`, `FUTURE_ARCHITECTURE`, `architecture/`, `marketing/`, `security/`) → `docs/legacy-iron/`
- `deploy/README.md` (IRON server details) → `docs/legacy-iron/IRON-DEPLOY-README.md`
- `.github/workflows/deploy.yml` (auto-deploys to security.ironatms.org) and `iron-shift-desktop.yml` → `docs/legacy-iron/workflows/`. **Never restore these.**
- `.agents/skills/composio` and `skills-lock.json` removed
- `.gitignore` now tracks `AGENTS.md` and `.claude/` (rules, skills, settings); IRON's `.mcp.json` exceptions removed

## Done in Phase 0 (15 Dec 2026)

**Decision (revised 16 Dec 2026, integration branch):** the storefront keeps `ecommerce`, `blog`, `contact` and `career` only. `ads`, `ai-writer`, `analytics`, `announcement`, `announcementadmin`, `calendar`, `e-wallet`, `fob-sms-gateway` and `notification-plus` are removed: no Rush Care or theme code referred to them, and fewer plugins means less to patch. `faq` and `location` are removed too. Reinstall any of them from Botble if the owner wants one back.

Removed (all were inactive, so nothing that runs changed; DB tables left in place):
- IRON plugins: `iron-analytics`, `iron-command`, `iron-documents`, `iron-enterprise`, `iron-recruiting`, `iron-scheduling`, `partners`, `services`, `team`. `HardenResponses` and the `RedirectToRoleConsole` pattern (as `TenantConsoleOnly`) were ported to `rush-care` first.
- Store and payment plugins: `marketplace`, `member`, `membership`, `shippo`, `quote-manager`, `fob-request-quote`, `fob-product-size-guide`, `stripe`, `paypal`, `paystack`, `razorpay`, `square`, `sslcommerz`, `mollie`, `cash-app-pay`. `payment` and `pesapal` stay.
- Content and integration plugins: `hotel`, `fob-mortgage-calculator`, `testimonial`, `youtube-feed`, `rss-feed`, `toc`, `newsletter`, `faq`, `support-tickets`, `fob-live-chat`, `fob-google-reviews`, `fob-geocoding`, `fob-google-maps-geocoding`, `fob-seo-meta-keywords`, `location`, `social-login`, `vig-ai`, `vig-contact-ggsheet`, `vig-reactions`, `vig-seo`. References from kept plugins to these are Botble's own guarded checks; `career`'s unused IRON `applications()` relation was deleted.
- `platform/themes/ironsecurity`, `agents/iron-shift-desktop`, `.mcp.example.json` (Telnyx).
- Seeders: all IRON and Botble demo seeders plus `files/` and `contents/`. `DatabaseSeeder` now calls `RushCareStoreSeeder` and the plugin's `RushCareSeeder`, which only add missing rows.

Still open: IRON comments and hooks patched into Botble core (`platform/core/base`: notification context, image size hints) are guarded by `class_exists` and now inert; strip them when core is next upgraded. `composer.json` extras for AWS and Google Drive not rechecked (needs `composer update --no-plugins` with network). `docker-compose.yml` kept; it reads `DB_DATABASE` from `.env`. `LoginSecurityService` and private uploads are still to port (Phases 4–5) from `../Iron-Security-main/`.

## Keep (Botble base the product uses)

| Item | Why |
|---|---|
| `platform/core/*` (acl, base, dashboard, media, setting, support, table, js-validation, icon, chart) | Admin shell, auth, ACL, tables, settings |
| `platform/packages/*` (page, menu, theme, slug, seo-helper, sitemap, shortcode, widget, revision, optimize, plugin-management, installer, get-started) | Botble needs these at boot; public pages (privacy notice, terms) |
| `plugins/payment`, `plugins/pesapal` | Phase 5 billing: Pesapal API client for the `PaymentProvider` |
| `plugins/audit-log` | Admin-side action log (product events use `rc_audit_log`) |
| `plugins/backup` | DB backups; restore test in Phase 5 |
| `plugins/language`, `plugins/translation` | Later local-language UI (Luganda, Runyankore-Rukiga, Rutooro) |
| `plugins/captcha` | Owner sign-up form |
| `plugins/cookie-consent` | Privacy-preserving defaults on public pages |
| `deploy/dev-setup.sh`, `deploy/dev.env.example` | Local setup (change `APP_NAME`, `DB_DATABASE` to `rush_care_dev`) |
| `.github/workflows/security.yml` | Keep; change `iron-*` paths to `rush-care` |
| `SECURITY.md` | Rewrite for Rush Care in Phase 0 (same reporting email) |

## Port into `platform/plugins/rush-care`, then remove the IRON original

| IRON source | Rush Care target | Phase |
|---|---|---|
| `iron-command/src/Http/Middleware/HardenResponses.php` (HSTS, nosniff, frame-ancestors, Permissions-Policy) | `rush-care/src/Http/Middleware/HardenResponses.php`; the CSP must allow the counter's service worker | 0 |
| `iron-command/src/Http/Middleware/RedirectToRoleConsole.php` | `TenantConsoleOnly` (keeps owners out of CMS pages) | 0 |
| `iron-command/helpers/timezone.php`, `ResolveUserTimezone` | `BusinessDate` + display helpers fixed to Africa/Kampala | 0 |
| `iron-command/helpers/currency.php` (stands in for ecommerce currency helpers on payment pages) | Check whether `payment` still needs it once ecommerce is gone; port only if so | 0 |
| `iron-command/src/Services/AuditService.php` pattern | `rc_audit_log` + `AuditLogger` service | 0 |
| `LoginSecurityService`, `EnforceLoginSecurity` (new-device email code, trusted devices, idle sign-out) | Owner/pharmacist login hardening | 5 |
| Private-upload serving (IRON ADR-001) | Prescription photos, exports | 4 |
| `deploy/deploy.sh` (save live edits → merge → clear caches → snapshot branch) | Rewrite for the Rush Care host; no IRON paths or IPs | 5 |

## Remove

| Item | Notes |
|---|---|
| `plugins/iron-command`, `iron-analytics`, `iron-documents`, `iron-enterprise`, `iron-recruiting`, `iron-scheduling` | Port the rows above first. `iron-command` also ships Claude/Codex plugins and `.mcp.json` files: remove with it |
| `plugins/partners`, `services`, `team` | IRON marketing content |
| `plugins/ecommerce`, `marketplace`, `e-wallet`, `membership`, `member`, `shippo`, `quote-manager`, `fob-request-quote`, `fob-product-size-guide` | Store/cart model doesn't fit a batch ledger. Rush Care has its own `rc_products` |
| `plugins/stripe`, `paypal`, `paystack`, `razorpay`, `square`, `sslcommerz`, `mollie`, `cash-app-pay` | Not Ugandan aggregators; Pesapal stays |
| `plugins/hotel`, `fob-mortgage-calculator`, `career`, `testimonial`, `youtube-feed`, `rss-feed`, `toc`, `ads`, `announcement`, `announcementadmin`, `newsletter`, `faq`, `calendar`, `notification-plus`, `support-tickets`, `fob-live-chat`, `fob-google-reviews`, `fob-geocoding`, `fob-google-maps-geocoding`, `fob-seo-meta-keywords`, `location`, `analytics`, `ai-writer`, `vig-ai`, `vig-contact-ggsheet`, `vig-reactions`, `vig-seo`, `social-login`, `contact`, `blog` | Not in MVP. Phase 7 may bring back `blog`/`contact` for the marketing site; reinstall from Botble then |
| `plugins/fob-sms-gateway` | Twilio/Msg91/Nexmo only; Rush Care's `MessagingProvider` replaces it |
| `platform/themes/ironsecurity` | Replace with a minimal `rushcare` theme: sign-up, privacy notice, terms. Phase 7 builds the marketing site |
| `agents/iron-shift-desktop` | IRON desktop agent |
| `database/seeders/*` (IRON and demo-store seeders, `files/`) | Replace `DatabaseSeeder` with Rush Care seeders |
| `skills-lock.json`, `.mcp.example.json` (Telnyx) | IRON tooling |
| `docker-compose.yml` | Keep only if you use Sail; set `DB_DATABASE=rush_care_dev` |
| `composer.json` extras for AWS S3/SES/Translate and Google Drive | Recheck after removal; drop what no remaining code uses (`composer update --no-plugins`, then check `git diff composer.lock`) |

## Phase 0 result (16 Dec 2026)

Removed, one commit per group on `rushcare-phase-0`:
1. `iron-*`, `partners`, `services`, `team`, `platform/themes/ironsecurity`, `agents/iron-shift-desktop`, `IronDynamicSeeder`, `IronSecurityThemeSeeder`, `.mcp.example.json`
2. `marketplace`, `e-wallet`, `membership`, `member`, `shippo`, `quote-manager`, `fob-request-quote`, `fob-product-size-guide`, `social-login`
3. `stripe`, `paypal`, `paystack`, `razorpay`, `square`, `sslcommerz`, `mollie`, `cash-app-pay`
4. `hotel`, `fob-mortgage-calculator`, `testimonial`, `youtube-feed`, `rss-feed`, `toc`, `ads`, `announcement`, `announcementadmin`, `newsletter`, `calendar`, `notification-plus`, `support-tickets`, `fob-live-chat`, `fob-google-reviews`, `fob-geocoding`, `fob-google-maps-geocoding`, `fob-seo-meta-keywords`, `analytics`, `ai-writer`, `vig-*`, `fob-sms-gateway`, plus `AnnouncementSeeder` and `TestimonialSeeder`

**Kept despite the Remove table** (ADR-002, the `rushcare` storefront):
- `ecommerce`, `blog`, `contact`, `career`
- `faq` and `location`, because `ecommerce` depends on them

Remaining plugins: audit-log, backup, blog, captcha, career, contact, cookie-consent, ecommerce, faq, language, language-advanced, location, payment, pesapal, rush-care, translation.

**IRON edits undone in kept code**
- Core admin notifications use plain `read_at` and permission checks again. IRON's `recipient_id`/`comment_id` columns and its `iron_notification_reads` table came from `iron-command`.
- Shift and image-spec hooks are gone from the core views.
- Career's structured job fields moved into the career migration `2026_09_22_000001_add_structured_job_fields_to_careers`, which is idempotent through its `hasColumn` guard. Its link to `JobApplication` was dropped.
- Marketplace calls in the ecommerce product form are guarded with `is_plugin_active`.
- The currency helper port lives in `rush-care/helpers/currency.php`.

**Checks**
- Run on the disposable `rush_care_test` DB, with every remaining plugin activated.
- `php artisan route:list en` shows 919 routes. Language replaces `route:list` with a version that takes a locale.
- `/`, `/products`, `/careers`, `/contact`, `/rush-care/sign-up`, `/counter` and `/admin/login` return 200.
- `rc:test` passes.

**Not done yet**
- No tables were dropped. IRON tables stay on any database that already has them. A dev-only cleanup migration that names each table can come later.
- The `composer.json` extras (AWS, Google Drive) were not rechecked, because composer can't download dist zips from this container.
- The ecommerce plugin's own `iron-auth-shell`/`overview` customer views still exist. The rushcare theme overrides them.

## How to remove a plugin safely

1. `grep -rn "<PluginNamespace>\\\\" platform app config routes` to find other code that uses it. Fix or port those uses first.
2. Deactivate it in admin (or `php artisan cms:plugin:deactivate <name>`), then delete the folder.
3. Drop its tables only on the dev DB, through a Rush Care migration that lists them explicitly. Never drop tables on a database that holds real data.
4. `php artisan optimize:clear && php artisan about && composer rc:test`
5. One commit per removed group: `phase-0: remove IRON ecommerce plugins`.
