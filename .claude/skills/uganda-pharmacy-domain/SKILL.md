---
name: uganda-pharmacy-domain
description: Domain rules for building pharmacy and drug shop software in Uganda — outlet types, NDA drug classes, records, expiry and batches (FEFO), recalls, antibiotics, credit sales, UGX money handling, and personal and health data rules. Use when designing or coding anything that sells, stocks, dispenses or records medicines for Ugandan pharmacies or drug shops. Not for clinical advice to patients.
---

# Uganda pharmacy domain

Read `references/regulatory-notes.md` for sources. Anything marked **VERIFY** must be confirmed against the current law or NDA guidance before release; Uganda passed a new National Drug and Health Products Authority Act in 2026, so older rules may have moved.

## Outlet types (drives what the app allows)

| Outlet | Who runs it | May sell | Software behaviour |
|---|---|---|---|
| Class C drug shop | Licensed seller (nurse, allied health professional) | Class C (over-the-counter) only | Products tagged Class A or B can't be added to a drug shop's stock or sold. Show why. |
| Retail pharmacy | Registered pharmacist in charge | All classes; Class A and Class B group I need a prescription | Prescription capture required for those classes; controlled drugs register for Class A |
| Wholesale pharmacy | Pharmacist | Supplies other outlets | Out of MVP scope |

Each product carries `drug_class` (A, B1, B2, C, exempt, non_medicine). The class comes from a curated master list, never from free text typed at the counter. Unknown class = `UNCLASSIFIED`, blocked for sale in drug shops until a pharmacist classifies it. **VERIFY** class lists against the current NDA schedules.

## Stock rules

- Stock is a ledger: every change is an append-only `stock_movement` (receive, sale, return, adjust, expire, transfer, recall). Current stock = sum of movements per batch. Never edit a quantity in place.
- Every receipt records batch number, expiry date, quantity, unit cost, supplier.
- Sell **FEFO** (first expiry, first out): default the batch with the nearest expiry that isn't expired.
- Expired batches can't be sold. Show them in an "Expired — remove from shelf" list with value at cost.
- Expiry warnings at 90, 60 and 30 days (configurable per shop).
- Units: track in the smallest dispensing unit (tablet, capsule, ml bottle). Pack sizes convert (1 box = 10 strips = 100 tablets). Prices can be per unit, strip or pack.
- Adjustments (breakage, count corrections) need a reason code and are shown to the owner.

## Recalls and quality

- A recall is a product + batch number(s). When one is entered, list every shop/batch holding it and block sale of those batches.
- Recall notices come from NDA public notices; entry is manual by an admin in MVP. Scraping public notices later is fine if the site's terms allow it.

## Sales

- A sale has lines (product, batch, quantity, unit price, line total), a payment method (cash, MTN MoMo, Airtel Money, credit, mixed) and an attendant.
- Money: integer UGX. No floats, no cents. Round only at display.
- Voids and edits after completion are separate records (never delete a sale); the owner sees them in the daily summary.
- Credit sales create a debt for a named customer with a phone number; repayments are separate records.
- Discounts need a reason and are limited per role.

## Antibiotics and safety prompts

- Products with `is_antimicrobial = true` show a short prompt to the seller (complete the course; refer if no improvement). Count antimicrobial sales without prescription in the owner report so pharmacists can act on stewardship.
- "Refer now" prompts (danger signs like a child with fever and convulsions) are optional content, written and signed off by a pharmacist. **NEEDS PHARMACIST REVIEW** before any clinical text ships.
- The app never suggests a dose on its own. Labels print the dose the dispenser entered.

## Records owners and inspectors ask for (VERIFY current requirements)

- Purchase records (supplier invoices with batch and expiry).
- Sales/dispensing records; prescription records for prescription-only medicines (pharmacies).
- Controlled drugs register for Class A (pharmacies).
- Expired and destroyed stock records.
- Exports: printable PDF and CSV per date range.

## People and data

- Personal data is covered by the Data Protection and Privacy Act 2019 and its 2021 Regulations; the regulator is the Personal Data Protection Office (PDPO) under NITA-U. Health information is special personal data.
- Collect the minimum: credit customers need name + phone. Don't store diagnoses in MVP. Prescriptions in pharmacies: prescriber name, date, patient name, items; photo optional and encrypted.
- Get and record consent before sending a customer SMS or WhatsApp reminders.
- Before storing personal data on servers outside Uganda, check the cross-border rules in the Act and the Regulations (**VERIFY**; consider a lawyer's opinion).
- Roles: owner, pharmacist/in-charge, attendant. Attendants see their own sales and stock levels, not costs or profit (configurable).

## Uganda practicalities

- Phones: low-cost Android, 2–3 GB RAM, Chrome. Test at 360–390 px wide.
- Power and internet drop: counter screens must work offline and sync later.
- Language: English UI first; keep strings in a translation file so Luganda, Runyankore-Rukiga, Rutooro and others can be added. Medicine names stay as on the pack.
- Mobile money at the counter is usually a customer sending to the shop's merchant code; record the transaction ID the attendant types or the SMS shows.
- Time zone Africa/Kampala (UTC+3).
