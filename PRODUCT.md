# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

- **Attendant** at the counter of a Ugandan drug shop or retail pharmacy, on a low-cost Android phone (360–390 px), often with a queue, bright light from the door and patchy internet. Job: find a medicine, sell it in under 20 seconds, take cash or mobile money, give a receipt.
- **Owner** who runs 1–3 outlets and is often away. Job: know what happened today (sales, voids, stock problems) from a phone or laptop, every evening.
- **Pharmacist in charge** (pharmacies only): sells, voids with a reason, checks stock and records.

Source: docs/PRD.md §2.

## Product Purpose

Phone-first, offline-capable stock and sales for Ugandan drug shops and pharmacies. It tells the owner what happened in the shop and stops the shop selling expired, recalled or restricted medicines. Success in the pilot: ≥ 4 shops record sales daily; zero expired or recalled batches sold through the app (PRD §7).

## Positioning

Free POS exists (Maisha Meds). Rush Care sells owner control and patient safety: attendant accountability, voids with reasons, the evening summary, expiry and recall blocking enforced on the device and re-checked on the server (PRD §3).

## Operating Context

Sales happen offline first; each sale gets a UUID v7 on the phone and syncs later. Payments: cash, MTN MoMo, Airtel Money (reference typed in), credit later. Receipts are shared as WhatsApp text or printed on 58 mm printers from the phone's print dialog. Barcode scanners act as keyboards. Money is integer UGX shown as "UGX 12,500". Dates in Africa/Kampala.

## Capabilities and Constraints

- Counter screens load no Botble admin assets; system fonts only (nothing to download on a 2 GB phone).
- Stock and sale tables are append-only; corrections are new rows (voids reverse stock).
- Drug classes and clinical text are never invented; seed data is marked NEEDS PHARMACIST REVIEW.
- Owner screens live on the counter layout under `/counter` (Botble admin redirects non-super users to its licence page).
- Undecided: final product name (Human task 2), PIN sign-in for attendants (Phase 2), credit book (Phase 2).

## Brand Commitments

- Name: Rush Care. Logo: blue cross with light-blue swoosh and the wordmark "Rush Care" (`public/brand/logo.png`, white-wordmark variant `public/brand/logo-light.png` for dark grounds).
- Brand colour is the logo blue, chosen by the owner on 15 Dec 2026 for the POS too (replacing DESIGN.md's earlier green). Green remains a status colour only.
- Voice: plain words for an attendant ("Expired — remove from shelf"), no jargon.

## Evidence on Hand

Demo shop seed ("Rush Care Demo Drug Shop", Kabarole) with 5 master products marked NEEDS PHARMACIST REVIEW. No real sales data, customers or testimonials: do not fabricate any.

## Product Principles

1. The sale never waits on the network.
2. Every block or warning names the reason and the next step.
3. The owner sees the truth, including voids and flags, not a flattering summary.
4. Worst-case data is the test case: long names, 0 stock, 7-digit totals, 360 px.

## Accessibility & Inclusion

Targets ≥ 48 px on the counter (≥ 44 px elsewhere), 4.5:1 text contrast, status never by colour alone, respects reduced motion, strings through translation files for later local languages (Luganda, Runyankore-Rukiga, Rutooro).
