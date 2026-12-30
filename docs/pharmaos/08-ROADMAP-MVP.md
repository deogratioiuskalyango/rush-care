# PharmaOS — Development milestones, MVP plan, team and equipment planning (v0.1)

## 1. First commercial milestone (from the brief)

> A demand-intelligence and manufacturing-coordination platform connected to **one licensed manufacturing partner**.

"Done" means all of these have happened:
- One GMP-certified Ugandan partner has signed contract-manufacturing and quality agreements.
- Demand data flows from at least 150 consenting outlets (Rush Care shops plus partner pharmacies).
- PharmaAI has ranked candidate products, and a pharmacist and the owner chose 3–5.
- The first production order was placed through the system.
- The first released batch was distributed with FEFO, and a recall trace for it was tested.

## 2. Phases

| Phase | Months | Goal | Build | Business / regulatory | Exit check |
|---|---|---|---|---|---|
| **P1 Foundation** | 1–3 | Data and trust | Core (orgs, users, RBAC, audit, e-signature), document control, product master, Rush Care bridge (consented aggregates), demand ingest + mapping, first forecast (baseline models), Command Centre read-only Q&A with citations | Company and PDPO registration; data-sharing agreement template; shortlist of 5 manufacturers; hire responsible pharmacist (part-time OK) | 50 outlets sending data; forecast WAPE measured on a holdout; audit trail and e-signature tests green; isolation (RLS) tests green |
| **P2 Coordination MVP** | 4–6 | First product chosen and ordered | Opportunity scoring, production planning, procurement (suppliers, RFQ, quotes with file, PO), contract-manufacturer portal (production orders, batch documents), light QMS (deviations, CAPA, change control) | Sign partner + quality agreements; choose 3–5 products; start registrations (or use the partner's); RFQs out | First production order sent and accepted; ≥ 3 real quotes stored; validation package v1 (URS, risk assessment, test evidence) for GMP modules |
| **P3 Distribution** | 7–12 | First batch sold and traceable | Warehouse (lots, quarantine/release, FEFO, counts, temperature logs), batch disposition, trade (buyers with licence check, orders, dispatch, delivery proof, invoices), recall trace, PharmaMobile (receiving, picking, counts, delivery) | Wholesale licence and warehouse approval (VERIFY); first registrations granted (VERIFY timing) | First batch released by our responsible pharmacist and delivered; mock recall traced in < 15 min; ≥ 60% of the first batch pre-sold |
| **P4 Scale and intelligence** | 12–24 | Repeatable, multi-partner | Agents with tool gateway (procurement, inventory, planning, distribution, QA drafting), supplier scoring, SaaS onboarding for other manufacturers, finance reports, equipment-planning module, edge gateway pilot (read-only telemetry at one partner, only if they agree) | Second partner; first SaaS customers; EAC registration study (Kenya first, VERIFY); own-plant decision paper with real quotes | Positive gross margin per product; forecast WAPE ≤ 25%; ≥ 2 paying SaaS customers |

Later (after 24 months, a separate decision): an own plant, full PharmaMES with electronic batch records, OPC UA/MQTT integration, robotics, computer-vision inspection, and multi-country registrations.

## 3. MVP scope (P1–P3)

**In:**
- Core and security.
- E-signature and audit.
- Document control.
- Product master.
- Demand ingest and the Rush Care bridge.
- Forecasts and opportunity scores.
- Command Centre with cited answers.
- Planning.
- Procurement.
- Contract-manufacturer portal.
- Light QMS.
- Warehouse with FEFO.
- Batch disposition.
- B2B trade with licence check.
- Recall trace.
- Mobile for warehouse and delivery.
- Validation package for GMP modules.

**Out (and why):**

| Out | Why |
|---|---|
| Own MES / electronic batch records | No own plant; partners keep their own batch records and we store their documents |
| Equipment control, OPC UA writes, robotics | Safety boundary; no plant |
| Computer vision | No line to inspect |
| Sterile or biological products | Different GMP class and risk |
| Multi-country | Registration cost and time |
| Customer credit / financing | Credit risk and licensing |
| Autonomous agent actions | Human approval principle |

## 4. Build order inside P1 (first application code, after this blueprint is approved)

1. Repo and service skeleton: `pharmaos-core` (Laravel 13, PostgreSQL 16, Redis), CI (lint, static analysis, tests, OpenAPI diff), and RLS isolation test harness.
2. Orgs, facilities, users, roles, permissions, MFA.
3. Audit events (append-only, hash chain) and e-signature service, with tests.
4. Document control.
5. Product master (substances, materials, products, packs, registrations). Seed data is limited to the owner's chosen products and marked `NEEDS PHARMACIST REVIEW`.
6. Demand sources, consents, the observations API, and the Rush Care bridge job on the Rush Care side.
7. `pharmaos-ai` (FastAPI): ingest, baseline forecasts (seasonal naive, ETS, gradient boosting), backtest metrics, and the forecast publish flow.
8. React web app shell, Command Centre (read-only, cited), forecasts and stock views.

Each step follows the Rush Care discipline: tests first for domain rules, the smallest complete change, ticked in a PharmaOS `PHASES.md`, and a reviewed diff.

## 5. Team: now vs later

| When | Role | Why now | FTE |
|---|---|---|---|
| Now (P1) | Founder / CEO | Partners, capital, regulators | 1 |
| Now | Responsible pharmacist / QA lead (can start part-time) | Product choice, quality agreements, sign-offs; legally needed for distribution | 0.5 → 1 |
| Now | Senior full-stack engineer (Laravel + React) | Core platform | 1 |
| Now | Data / ML engineer (Python) | Ingest, forecasts, evaluation | 1 |
| P2 | Regulatory affairs officer | Registrations, dossiers | 1 |
| P2 | Procurement and partner manager | RFQs, supplier qualification, manufacturer relationship | 1 |
| P3 | Warehouse supervisor + 1–2 operators | GDP warehouse | 2–3 |
| P3 | Sales / account managers | Pharmacies, wholesalers, institutions | 1–2 |
| P3 | Mobile engineer (Expo) or second full-stack | PharmaMobile | 1 |
| P3 | Finance and admin | Invoicing, payments, compliance filings | 1 |
| P4 | Validation / CSV specialist (contract OK) | GMP computer-system validation | 0.5 |
| P4 | Customer success (SaaS) | Onboarding other manufacturers | 1 |
| Later (own plant) | Production manager, QC lab analysts, maintenance and automation engineers, OT/IEC 62443 security | Only with a plant | — |

Advisors on contract from the start: pharmacy-law advisor, tax advisor, data protection advisor.

## 6. Equipment-planning module (spec; build in P4)

Purpose: collect the real facts needed for the own-plant decision, without inventing any.

- **Register** (`equipment_items`): category, purpose, process step, required output (from the production plan), status.
- **Specs** (`equipment_specs`): key/value/unit, each with a required `source` (`quote`, `datasheet`, `estimate`) and a file link. The UI shows estimates in amber and refuses to total "capacity" from estimates.
- **Quotes** (`equipment_quotes`): supplier, price, currency, incoterm, lead time, what's included (installation, training, IQ/OQ), validity, file. Comparison views use quotes only.
- **Capacity check:** required units per shift (from the forecast) vs the quoted rated output × an OEE assumption entered by the user and labelled `ESTIMATE`.
- **Utilities and GMP:** power, compressed air, water grade, HVAC class, footprint, and GMP suitability notes. Each is sourced.
- **Validation plan:** DQ/IQ/OQ/PQ documents per item, linked to document control.
- **Decision paper export:** a PDF/xlsx built from quotes and sourced specs only, with any gaps listed in a "Missing facts" section.

## 7. Risks to the plan

| Risk | Mitigation |
|---|---|
| Registration takes longer than 12 months | Start with products the partner already has registered (we pay for supply under our distribution); model Y2 own-brand start |
| Partner loses or lacks GMP for the dosage form | Supplier qualification before contract; second partner shortlisted |
| Outlets won't share data | Value back to them (free Rush Care features, benchmarks); aggregates only; clear consent |
| Forecasts are weak on sparse data | Baselines first, honest accuracy reporting, human review of every make-next decision |
| Cash runs short at $500k | Phase spend; distribution only after licence and first contracts; see `07-FINANCIAL-MODEL.md` |
| Law changes under the new Act | Jurisdiction as data; quarterly regulatory review with advisor |
