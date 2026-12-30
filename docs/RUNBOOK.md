# Rush Care runbook

What to do on the production server. Everything here runs on the server, never against IRON Security's server or repo.

Before the first deploy, these human tasks must be done: 5 (where personal data may be hosted), 12 (host, MySQL, domain, SSL) and 16 (Botble licence). See `docs/HUMAN-TASKS.md`.

## 1. First-time server setup

Needs PHP 8.4+ with the extensions in `composer.json` plus `calendar` (Botble's PDF helper needs it through ArPHP; check with `php -m | grep calendar`), MySQL 8, Composer, Node 20+, `mysqldump` and `mysql` on the PATH, `gzip`, and HTTPS.

1. Clone the repo into the app folder and point the web root at `public/`.
2. `cp .env.example .env`, fill it in, then `php artisan key:generate`. Must-haves:
   - `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://<domain>`
   - `DB_*` for the production database
   - `MAIL_*` for a real mailer (sign-in codes go by email)
   - `QUEUE_CONNECTION=database`
   - `RUSH_CARE_BACKUPS=true`
   - `RUSH_CARE_SUPPORT_WHATSAPP=2567XXXXXXXX` (the support line, digits only)
   - Payments: leave `RUSH_CARE_PAYMENTS=manual` until Pesapal is tested in sandbox. Then set `RUSH_CARE_PAYMENTS=pesapal` with the `RUSH_CARE_PESAPAL_*` keys (see §6).
3. `bash deploy/deploy.sh` (it also takes the first backup).
4. Cron, one line for the app user (`crontab -e`):
   ```
   * * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
   ```
   This runs evening summaries every 15 minutes, the nightly backup (01:30), the weekly restore test (Sunday 04:00), recall messages and retention.
5. A queue worker that restarts if it dies. Use Supervisor or systemd, for example:
   ```
   [program:rush-care-queue]
   command=php /path/to/app/artisan queue:work --sleep=3 --tries=3 --max-time=3600
   autostart=true
   autorestart=true
   user=<app user>
   ```
   Without it, recall messages and evening summaries wait in the `jobs` table.
6. Sign in at `/admin` as the Rush Care admin. Give staff accounts the "Shops and billing" and "Recalls" permissions only if they need them.

## 2. Deploy

```
cd /path/to/app && bash deploy/deploy.sh
```
The script takes a backup, refuses to run if the server has uncommitted edits or `APP_DEBUG` is on, migrates, rebuilds caches and restarts the queue. Counters keep selling offline during the minute the site is down. After a deploy, open `/counter` and make a test sale.

To roll back code: `git checkout <previous commit>` then run steps 3 and 6 of the script by hand. A migration that has run stays in place. Restore the database (§3) only if data is wrong, because a restore loses every sale since the backup.

## 3. Backups and restore

- Nightly: `php artisan rush-care:backup` writes `storage/app/backups/rush-care-<date>.sql.gz` (mode 600) and keeps 14 days (`RUSH_CARE_BACKUP_KEEP_DAYS`).
- Weekly: `php artisan rush-care:backup --verify` loads the newest dump into a scratch database (`<db>_restore_check`, or `RUSH_CARE_RESTORE_DB`), compares row counts and the append-only triggers against live, then drops the scratch database. The database user needs CREATE and DROP rights for it. A failure is reported to the error log (and to Sentry if it is set up).
- Off-server copy: dumps hold customer names, phone numbers and prescriptions. Copy them off the server only encrypted, e.g. `gpg --symmetric --cipher-algo AES256 file.sql.gz`, to storage that the item 5 decision allows. Keep the passphrase outside the server.

Restore after data loss:
1. `php artisan down`
2. Make a dump of the current state first, even if it is broken: `php artisan rush-care:backup`
3. `gunzip -c storage/app/backups/<file>.sql.gz | mysql -h <host> -u <user> -p <db>`
4. `php artisan optimize:clear && php artisan up`
5. Tell owners. Phones still hold any sales they had not synced, and send them on their next sync. Sales that synced after the backup was taken are lost unless a phone still has them.

## 4. Rotate keys

| What | How | Effect |
|---|---|---|
| `APP_KEY` | Don't rotate casually. It encrypts prescriber and patient names and prescription photos. Rotating needs a re-encryption script (not written). | Old encrypted data becomes unreadable. |
| Database password | Change it in MySQL, update `DB_PASSWORD`, `php artisan config:cache` | None for users. |
| Mail password | Update `MAIL_PASSWORD`, `php artisan config:cache` | None. |
| Pesapal key/secret | New keys in the Pesapal dashboard, update `RUSH_CARE_PESAPAL_KEY`/`_SECRET`, `php artisan config:cache` | Payments in progress still complete; their status is checked with the new keys. |
| PharmaOS key | Update `RUSH_CARE_PHARMAOS_KEY`, `php artisan config:cache` | None. |
| A counter phone's token | Owner: Team → Revoke, then pair again | That phone stops syncing until it is paired. Its unsent sales stay on it. |
| All sign-ins for one person | Admin → Users → change password | Botble ends their other sessions. Trusted devices still skip the email code, so also delete their rows in `rc_trusted_devices`. |

## 5. Breach plan

A breach is any personal data (customer names and phones, prescriptions, staff details) seen, copied, changed or lost by someone who shouldn't have it. A lost unlocked counter phone counts.

1. **Contain (first hour).** Revoke the phone's token, change the exposed passwords or keys (§4), or put the site in maintenance mode (`php artisan down`). Keep the logs (`storage/logs`, web server logs, `rc_audit_log`). Don't wipe the server.
2. **Find out (same day).** What data, which shops, how many people, since when. The audit log records exports, erasures, prescription views and device pairing.
3. **Notify.** The Data Protection and Privacy Act 2019 requires the data controller to notify the PDPO (Personal Data Protection Office) of a breach. The exact deadline and the format must be confirmed with the lawyer (human task 5). **NEEDS LEGAL REVIEW.** Until then, notify the PDPO and the affected shop owners immediately after containing the breach. Each shop owner is the data controller for their customers, and Rush Care processes the data on their behalf.
4. **Record.** Write what happened, what was done and when in a dated file in a private folder (not in this repo).
5. **Fix.** The root cause, then a test that would have caught it.

Who: the Rush Care owner leads. Name a second person who can act when the owner can't be reached. That is a human decision and goes here once made.

## 6. Payments (Pesapal)

1. Get sandbox keys from Pesapal. Set `RUSH_CARE_PAYMENTS=pesapal`, `RUSH_CARE_PESAPAL_ENV=sandbox`, and the key and secret.
2. Register the IPN URL `https://<domain>/api/rush-care/v1/payments/pesapal/ipn` with Pesapal (their RegisterIPN call or dashboard) and put the returned id in `RUSH_CARE_PESAPAL_IPN_ID`.
3. Pay for one month from Billing on a test shop. Check that the payment shows as paid and that "Paid until" moves forward by one month.
4. Check every call in `PesapalPaymentProvider` against Pesapal's current API 3.0 docs. Only then switch `RUSH_CARE_PESAPAL_ENV=live`, with the owner's say-so.

Money a shop pays some other way (setup fee, bank transfer): Admin → Rush Care → Shops → Record a payment received.

Billing states: a shop is **paid** up to its paid-until date, then **overdue** for 14 days (`RUSH_CARE_GRACE_DAYS`), then **read-only**. Read-only stops stock-in, products, staff and phone pairing. Selling, syncing, voids, cash counts and paying always work.

## 7. Monitoring

- `storage/logs/laravel.log`: errors, failed backups, rejected sync batches.
- Admin → Rush Care → Shops: a phone not seen for more than a day shows in red, and flagged sales (oversold, rule breaks) show per shop.
- Sentry (optional): `composer require sentry/sentry-laravel --no-plugins`, then set `SENTRY_LARAVEL_DSN`. It isn't installed by default.
