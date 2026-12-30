# Rush Care — Product requirements (working name)

Version 0.2 · 20 Nov 2026 · Owner: Deogratious (pharmacist)

Changes from 0.1 (DawaDesk pack): product renamed to Rush Care (working name; 🧑 final name is Human task 2). Stack moved to Laravel + Botble + MySQL (ADR-001). Rush Care Pharmacy is pilot shop #1. Scope below is unchanged.

## 1. Why this exists

Uganda has more than 14,000 licensed drug outlets. Most are small drug shops and retail pharmacies where the owner is often not at the counter. Owners lose money to cash and stock leakage, expired stock and unpaid credit, and find out weeks later. Patients are put at risk when expired, recalled or wrongly classed medicines are sold.

Rush Care is a phone-first stock and sales system that tells the owner what happened in the shop every evening and stops the shop from selling medicines it shouldn't.

**Promise to owners:** "Know what happened in your shop today, from your phone, every evening."

**Promise to patients (quietly built in):** no expired medicine, no recalled batch, and no restricted medicine sold where it isn't allowed.

## 2. Users

| User | Situation | Needs |
|---|---|---|
| Owner | Runs 1–3 outlets; often works elsewhere | Daily summary on WhatsApp, cash vs expected, who did what, expiry and credit at a glance |
| Attendant | Sells at the counter on a cheap Android phone | Find a product fast, sell in under 20 seconds, works with no internet |
| Pharmacist in charge | Pharmacies only | Prescriptions, controlled drugs register, records for inspection |
| Rush Care admin (you) | Supports shops | Onboard shops, maintain the medicine master list, enter recalls, billing |

## 3. Competition and position

Maisha Meds offers free pharmacy POS software in Uganda (grant-funded, about 5,000 facilities across 4 countries). Generic POS apps are everywhere. Rush Care doesn't compete on "basic POS". It sells **owner control and safety**: attendant accountability, cash counts, the evening summary, expiry and recall blocking, and drug-class rules. Validation interviews (see `docs/INTERVIEWS.md`) decide whether this holds.

Maisha Meds is also launching a reimbursement programme in Uganda (2026), which pays shops to use its app. Rush Care must work for shops that also run Maisha, or replace it in the owner's eyes. The moat plan (history the shop won't want to lose, owner-side features a free attendant tool won't prioritise, pharmacist trust, a curated master list, channel partners) is in `docs/STRATEGY-MOAT.md`.

## 4. MVP scope (must ship for pilots)

1. **Medicine master list** curated by admin: name, generic, strength, form, pack sizes, drug class (A / B1 / B2 / C / exempt / non-medicine), antimicrobial flag. Shops pick from it; they can add non-medicine items freely.
2. **Stock in**: supplier, batch, expiry, quantity, unit cost, selling price. Excel/CSV import for opening stock.
3. **Counter sales** offline: search, FEFO batch pick, cash / MTN MoMo / Airtel Money / credit / mixed, receipt share via WhatsApp or print.
4. **Attendant PINs and audit log**: every sale, void, discount, adjustment tied to a person and time.
5. **Closing cash count** with variance flagged.
6. **Evening summary** to owner on WhatsApp (SMS fallback): sales, cash expected vs counted, MoMo total, voids/edits/discounts, low stock, expiring within 90 days, credit owed, antimicrobial sales.
7. **Expiry view** (30/60/90 days, value at cost) and blocking of expired batches.
8. **Credit book** with consented SMS reminders.
9. **Drug-class enforcement**: drug shops can't stock or sell Class A/B; pharmacies record prescriptions for Class A and B1; controlled drugs register for Class A.
10. **Recalls**: admin enters product + batches; affected stock is blocked and owners are told.
11. **Record exports** (PDF/CSV): purchases, sales, prescriptions, controlled drugs, expired/destroyed stock.
12. **Billing**: setup fee + monthly subscription per shop; payment link through an aggregator; admin can mark paid manually.

## 5. Not in MVP

EFRIS, insurance claims, online shop (changed: see ADR-002, the storefront theme is now in scope), branch transfers, full accounting, card payments, own payment gateway, AI features, clinical decision support beyond pharmacist-approved prompts, wholesale.

## 6. Later (only if pilots pay)

Reorder suggestions from sales speed · multi-branch dashboard · supplier ordering · MoMo payment prompts at the counter · local-language UI · adherence reminders for chronic patients (with consent) · anonymised medicine availability reports for district health teams (with consent) · SOP/knowledge assistant for attendants · EFRIS for VAT-registered pharmacies.

## 7. Success measures

Pilot (8 weeks, 3–5 shops): ≥ 4 shops record sales daily; owners open the evening summary ≥ 5 days a week; ≥ 3 convert to paid; ≥ 1 owner names a discrepancy caught or expiry loss avoided; zero expired or recalled batches sold through the app.

Moat (tracked from the pilot): months of ledger history per shop; shops lost per month; share of new shops from referral or channel; shops per district; shops consenting to share data with PharmaOS.

Year 1: 100 paying shops (≈ UGX 5M monthly recurring at UGX 50k/shop).

## 8. Pricing (starting point, adjust after interviews)

Setup UGX 300,000 per shop (includes opening stock entry and attendant training). UGX 50,000 per shop per month. Pilot shops: free or discounted for 4–6 weeks. TEST in interviews before fixing: (a) setup fee waived on annual prepay; (b) first month free, second month free too if the summary shows no money found in 30 days.

## 9. Constraints

- Works on a 2 GB RAM Android phone in Chrome at 360 px; usable offline for a full trading day.
- Sale completion under 20 seconds for a repeat item.
- Data Protection and Privacy Act 2019 compliance (see `docs/COMPLIANCE.md`).
- All clinical text reviewed by a licensed pharmacist before release.
