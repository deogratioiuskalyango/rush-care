# Security policy — Rush Care

Rush Care holds stock, sales and (later) customer and prescription records for Ugandan drug shops and pharmacies. Health data is special personal data under the Data Protection and Privacy Act 2019, so we treat any leak between shops as a serious bug.

## Reporting a problem

Email **deogratiouskalyango@gmail.com** with "SECURITY" in the subject. Do not open a public issue.
Include the page or API route, what you did and what happened. We acknowledge within 2 working days.

Most wanted: one shop seeing or changing another shop's data, a sale or stock row that can be edited or deleted, a way to sell an expired, recalled or Class A/B item in a drug shop without the owner seeing a flag.

## What protects the system today

- **Shop isolation**: MySQL has no row-level security, so every business table carries `shop_id` and its model uses the `BelongsToShop` scope, which returns no rows when no shop is set. Routes check `rc_memberships` (`EnsureShopMember`). The isolation tests in `platform/plugins/rush-care/tests/Feature/Tenancy/` must pass before any release.
- **Records that can't be rewritten**: stock movements, sales, sale lines, payments and the audit log are append-only. The models refuse updates and deletes, and MySQL triggers refuse them too. Corrections are new rows.
- **Access**: owners and pharmacists are Botble users with Rush Care permissions only; `TenantConsoleOnly` keeps them out of CMS admin pages. Super admins manage the platform.
- **Input**: form and counter API input is validated on the server (FormRequests); CSRF on every form; rate limits on sign-up, stock-in and counter sync.
- **Browser**: HSTS and Secure cookies on HTTPS, `nosniff`, `frame-ancestors 'self'`, `base-uri 'self'`, `object-src 'none'`, and a Permissions-Policy that allows camera and location for this site only (`HardenResponses`).
- **Messages and money**: SMS/WhatsApp and payments go through `MessagingProvider` and `PaymentProvider`. Development uses `log` and `manual`, which send and charge nothing. Rush Care never holds customers' money; live payments will go through Pesapal.
- **Secrets**: only in `.env`, never committed (`.env.example` lists the keys). CI fails if a `.env`, key or SQL dump is tracked.

## Built since Phase 0, and what is still open

Built: device tokens for paired counter phones and hashed staff PINs (Phase 2), encrypted prescription photos on private storage (Phase 4), new-device email codes, idle sign-out and a nightly backup with a weekly restore test (Phase 5). See `docs/RUNBOOK.md`.

Still open before real patient data goes in: a production host on HTTPS, PDPO registration (human task 4), and a lawyer's review of the privacy notice, retention periods and breach plan.

## Updating PHP packages

Check with `composer audit --no-plugins`. Dependabot alerts are off for this repo, so run it before each release.

Update **with** composer plugins on. The merge plugin then reads each plugin's own `composer.json`. With `--no-plugins`, `composer update` can't see those files and removes packages the plugins need (for example the QR code library that shipping labels use). The same thing happens when Dependabot rebuilds the lock. Updating needs no GitHub sign-in (the Purifier repository is set to `no-api`).

```bash
composer update vendor/package --with-dependencies --ignore-platform-req=ext-calendar
git diff composer.lock   # every "removed" package must belong to a removed plugin
composer audit --no-plugins
```

Keep production packages working on PHP 8.3, the lowest version `composer.json` allows: Symfony stays on 7.4 (`--with symfony/<name>:^7.4`) until the floor moves to 8.4. Install (as opposed to update) still uses `--no-plugins`: `composer install --no-dev --optimize-autoloader --no-plugins`. GitHub Actions versions are still updated by Dependabot.
