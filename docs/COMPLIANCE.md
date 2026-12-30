# Compliance notes (working, not legal advice)

Confirm each item with the regulator or a lawyer before pilots. Sources are in the `uganda-pharmacy-domain` skill (`references/regulatory-notes.md`).

## Medicines (NDA)

- Drug shops sell Class C only; pharmacies may stock all classes; Class A and Class B group I need a prescription. The app enforces this from the product's class.
- A new National Drug and Health Products Authority Act came in 2026. **Before pilots:** get the current schedules and record-keeping rules from NDA and update the master list and exports.
- The medicine master list and every clinical prompt are reviewed and signed off by a licensed pharmacist (record who and when in `products.reviewed_by/at`).
- The app records what was dispensed. It never decides a dose or a diagnosis.

## Personal data (Data Protection and Privacy Act 2019, Regulations 2021)

- 🧑 Register Rush Care (the company) with the PDPO as a data controller/processor before collecting customer data.
- Collect the minimum: credit customers (name, phone), prescriptions in pharmacies (prescriber, patient name, items, date). No diagnoses in MVP.
- Prescriptions are health data = special personal data: restrict to owner/pharmacist roles, encrypt photos, log access.
- Consent recorded before any reminder message; easy opt-out ("Reply STOP").
- Data subject rights: export and delete a customer's data from the owner screen.
- Hosting: the Regulations include an undertaking not to process or store personal data outside Uganda. The current Laravel host (Hostinger, as used by IRON) stores data abroad. **Before pilots:** get a lawyer's view. Options: (a) keep personal data minimal and get the required approvals, (b) host the app and MySQL in a Ugandan data centre (the Laravel + MySQL stack runs on any Ugandan VPS or cPanel host, so this is a config change), or (c) keep customer names/phones only on devices. Record the decision here.
- Breach plan: who to notify and how fast; put it in `docs/RUNBOOK.md`.
- Contracts: shops are data controllers for their customers; Rush Care processes on their behalf. Draft a short data processing clause in the terms.

## Messaging

- WhatsApp: Meta Business verification and approved utility templates (🧑). Respect the 24-hour customer-service window; outside it, only templates.
- SMS: registered sender ID with the provider (🧑).

## Software licences

- Botble CMS (`platform/core`, `platform/packages`, many plugins) is a commercial CodeCanyon product. The IRON Security licence covers one end product. Rush Care is a separate product that charges shops, so it probably needs its own licence, likely the Envato "Extended" licence. 🧑 Check Botble's licence terms and buy the right one before charging any shop (Human task 16). If that costs too much, the fallback is plain Laravel without Botble (ADR-001, "Rollback").
- Third-party skills and tools follow `docs/REPOS-AND-SKILLS.md`. No GPL/AGPL code goes into the product.

## Payments and tax

- Collect subscriptions only through a licensed aggregator. Rush Care never holds shop or patient money.
- Issue invoices to shops; register for taxes as required for the business (🧑 accountant).
- EFRIS is out of MVP; add only for VAT-registered pharmacies when asked.
