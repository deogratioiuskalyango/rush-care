# Rush Care

Phone-first stock and sales for Ugandan drug shops and pharmacies. Rush Care gives the owner an evening summary of what happened in the shop. It also stops the shop selling expired, recalled or restricted medicines.

This repository holds the code written for Rush Care and PharmaOS, under the [MIT licence](LICENSE).

## What's here

| Path | What it is |
|---|---|
| `platform/plugins/rush-care/` | The Rush Care plugin: domain rules (`src/Domain`), services, the offline counter PWA, owner and admin screens, the sync API, migrations and tests |
| `platform/themes/rushcare/` | The Rush Care storefront theme |
| `pharmaos/` | PharmaOS P1: `core` (Laravel), `ai` (forecasting service), `web` (front end) |
| `docs/` | PRD, architecture, build phases, design, compliance, decisions, guides |
| `deploy/` | Setup, deploy and test-database scripts |

## Not included: Botble CMS

The full application runs on Laravel and [Botble CMS](https://botble.com). Botble is a commercial product with its own licence, so it is **not** in this repository and is not covered by the MIT licence. The plugin and theme here are installed into a licensed Botble app, under `platform/plugins/` and `platform/themes/`.

For the same reason, six storefront views that are close edits of Botble's own views are not here: `views/ecommerce/{cart,compare,wishlist,product}.blade.php` and `views/ecommerce/includes/{product-detail,product-gallery}.blade.php`. Without them, the theme falls back to Botble's versions.

## Tests you can run here

The domain rules and the counter's offline logic are pure PHP and JavaScript, so they run without Botble, Laravel or a database:

```
composer install
vendor/bin/phpunit   # domain rules: money, stock ledger, FEFO, expiry, drug class, PIN, billing, ...
npm test             # counter: rules parity, outbox, PIN, UUID v7
```

The PHP and JS rules share test vectors in `platform/plugins/rush-care/tests/fixtures/`.

The Feature tests (tenancy isolation, append-only ledgers, HTTP routes, sync) need the full app and a MySQL database, so they only run there.

## Hard rules

- Money is whole Uganda shillings (UGX), never floats.
- Sales, stock movements and the audit log are append-only.
- A completed offline sale is never rejected; problems are flagged for the owner.
- Every shop's data is isolated from every other shop's.
- Drug classes and clinical text are never invented: each is marked `NEEDS PHARMACIST REVIEW` until a pharmacist signs it off.

See `AGENTS.md` for the full list. `AGENTS.md` and `docs/` describe the full app, so some commands (`composer rc:*`) and links (`docs/legacy-iron/`, IRON Security's old notes) only exist there.
