# ADR-002 — Customer storefront with home delivery

Date: 23 Nov 2026 · Status: accepted (owner request in session)

## Context
The PRD listed "online shop" as out of scope for the MVP. The owner asked for a customer-facing online pharmacy with a modern, animated design: search, categories, deals, cart, checkout, prescription orders and home delivery with order tracking, in the style of large online pharmacies and marketplaces.

## Decision
- Build the storefront as a Botble theme, `platform/themes/rushcare`, on the bundled `ecommerce` plugin (products, cart, checkout, orders, shipments, order tracking, customer accounts). This replaces the `ironsecurity` theme, which depended on IRON plugins (`iron_company()` crashed the site when `iron-command` was turned off).
- The design is our own. We take common online-pharmacy patterns (search-first header, category rail, deals with countdown, prescription upload, delivery stepper, phone tab bar) but copy no other company's name, logo, copy, images or layout.
- Delivery uses ecommerce shipping zones/rules (UGX, based on order value) and shipment statuses. The tracking page maps statuses to four steps: placed → checked and packed → on the way → delivered.
- Prescriptions: the theme does **not** store prescription images. Customers send them by WhatsApp or email, and products tagged `Prescription required` show a badge. Storing prescriptions online (encrypted, access-logged, PDPO rules) is a `rush-care` plugin task in Phase 4.
- The counter/stock product (Phases 0–5) is unchanged and still the main build. Storefront orders do not touch `rc_stock_movements` yet; linking them is a later task (see PHASES.md "Storefront").

## Consequences
- The storefront can go live before the counter app is finished, so prices, product classes and delivery fees must be checked by the pharmacist first (seed data is NEEDS PHARMACIST REVIEW).
- Selling prescription-only medicines online needs the pharmacist to confirm each order before dispatch. Check the current NDA rules on online sale and delivery of medicines (VERIFY, see `uganda-pharmacy-domain`).
- Botble ecommerce money is stored as decimals; the store is set to UGX with 0 decimals. The integer-UGX rule still applies to everything in `rc_*` tables.
