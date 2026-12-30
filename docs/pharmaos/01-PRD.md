# PharmaOS — Product requirements (blueprint, v0.1)

Status: **draft for owner approval** · Date: 14 Dec 2026 · Working name: PharmaOS (an industrial platform of the Rush Care group)

No application code is written for PharmaOS until this document, the architecture, the regulatory matrix and the MVP scope are approved (owner brief, §13).

---

## 1. What we are building

An AI-native pharmaceutical industrial platform, starting in Uganda, that earns a share of the value of medicines **made, procured, packed and distributed** through its network. Owning a POS, an online pharmacy or an ERP is not the goal. They are inputs:

| Asset we own | Why it matters |
|---|---|
| Demand data (sell-through from pharmacies, hospitals, wholesalers) | Tells us what to make, how much and when, before a competitor knows |
| Manufacturing relationships and, later, capacity | Where most of the margin is |
| Batch-level traceability from raw material to patient-facing outlet | Licence to operate; recall speed; trust with institutions |
| Procurement network (API, excipient and packaging suppliers) | Cost advantage and supply security |
| Distribution relationships (wholesalers, pharmacies, institutions) | Guaranteed off-take for what we make |

### How the existing Rush Care product fits

Rush Care already has two of the edges the platform needs:

- **Rush Care counter (Phases 0–5):** a stock and sales system for drug shops and pharmacies. With each shop's written consent, its aggregated, anonymised sell-through becomes the platform's first **demand signal**. Every connected shop is a demand sensor.
- **Rush Care storefront (ADR-002):** a consumer channel, and with a B2B catalogue, the first **distribution outlet** for products we make.

PharmaOS is built **on top of** these, not instead of them. See ADR-003.

## 2. The five divisions → software products

| Division | Product | First version (MVP) | Later |
|---|---|---|---|
| A. AI intelligence | **PharmaAI** | Demand forecast per molecule/strength/region from Rush Care + partner data; shortage watchlist; "what should we make next quarter" ranking with evidence | Capacity optimisation, price intelligence, agent workflows |
| B. Manufacturing operations | **PharmaMES** | Production planning and orders placed with **one contract manufacturer**; batch records received from them; costing per batch | Own MES on our own lines; eBMR; equipment scheduling |
| C. Automation & robotics | **PharmaRobotics** | None in the MVP. Equipment register and planning only. | OPC UA/MQTT telemetry, CV inspection, predictive maintenance, ROS 2 handling |
| D. Procurement & supply | **PharmaTrade (buy side)** | Supplier register and qualification, RFQ, PO, receiving with CoA | Supplier marketplace, demand aggregation auctions |
| E. Distribution | **PharmaTrade (sell side)** | B2B ordering for licensed pharmacies/wholesalers, batch traceability, recall | Institutional tenders, distributor management, credit |

Shared: **PharmaOS Core** (identity, organisations, facilities, roles, audit, e-signatures, documents) and **PharmaMobile** (warehouse, receiving and ordering on Android).

## 3. Users

| Persona | Organisation type | Top jobs |
|---|---|---|
| Executive (CEO, finance) | Our company | What to make, what it earns, where cash goes |
| Supply-chain planner | Our company | Turn the forecast into production orders and purchase orders |
| Qualified/responsible pharmacist | Our company | Approve products, suppliers, batch release for distribution, recalls |
| QA manager / QC analyst | Our company or partner manufacturer | Deviations, CAPA, change control, CoA review, batch disposition |
| Production manager / operator | Partner manufacturer (MVP), our plant (later) | Receive orders, record batch, report yield |
| Warehouse officer | Our warehouse / 3PL | Receive, quarantine, release, pick FEFO, dispatch |
| Procurement officer | Our company | Suppliers, RFQs, POs, deliveries |
| Buyer | Pharmacy, wholesaler, hospital | Order, track, receive, report problems |
| Supplier user | Raw material / packaging supplier | Answer RFQs, upload CoAs and documents |
| Regulator liaison | Our company | Dossiers, licences, inspection evidence |

## 4. Product principles (hard rules)

1. **AI recommends, people decide.** Every recommendation shows data used, assumptions, confidence and limits. Product release, process changes, supplier qualification, regulatory submissions and batch disposition need a named, authorised human signature.
2. **No AI or software path can change a critical process parameter or bypass a safety interlock.** Industrial control stays in validated PLC/SCADA systems with human operators. PharmaOS reads telemetry; it does not write set-points in any version until a validated, risk-assessed change says otherwise.
3. **Data integrity (ALCOA+):** attributable, legible, contemporaneous, original, accurate, complete, consistent, enduring, available. Every GMP record is append-only with an audit trail; corrections are new entries with a reason.
4. **Demonstration data is labelled.** Every demo row carries `is_demo = true` and shows a DEMO badge; demo data never mixes with real production records.
5. **No invented facts:** no supplier prices, machine capacities, drug classes or regulations without a source. Unknowns are marked `VERIFY` or `NEEDS QUOTE`.
6. **Software is not compliance.** A validated system helps a licensed facility comply; it does not make a facility, product or person compliant.
7. **Uganda first, region-ready:** jurisdiction is a field on licences, registrations, products and rules, never hard-coded.

## 5. MVP (first commercial milestone)

**Goal:** prove the economics with a functioning **demand-intelligence and manufacturing-coordination** platform connected to **one licensed contract manufacturer**, selling one to three registered products to Rush Care pharmacies and wholesalers.

In scope:
- Core: organisations, facilities, users, roles, audit log, e-signature (Part 11-style: re-authenticate + meaning + timestamp), document control (SOPs, specs, CoAs).
- Product master: molecule, strength, dosage form, pack, registration record per jurisdiction, specs.
- PharmaAI v1: demand forecast (statistical baseline + gradient-boosted model), shortage watchlist, make-next ranking, AI Command Centre (questions answered from our own data with citations).
- Planning: forecast → production plan → production order to the partner manufacturer → expected batches.
- Procurement: suppliers, qualification status, RFQ, quotes compared, PO, receiving with CoA, quarantine/release.
- Quality (light): deviations, CAPA, change control, batch disposition record for **our** release-for-distribution decision (the manufacturer's QP/QA release stays theirs).
- Warehouse: batches, quarantine/released/rejected states, FEFO picking, expiry, stock count.
- Distribution: B2B catalogue for licensed buyers (licence number checked), orders, dispatch, delivery proof, batch-level traceability, recall to every buyer of a batch.
- Rush Care bridge: consented, aggregated sell-through feed from counter shops.

Out of the MVP (with reason):
- Own factory and own MES execution → needs capital, premises licence and validation (12–24+ months).
- OPC UA/MQTT/PLC, robotics, computer vision → nothing to connect to until there is a line we operate or a partner allows it.
- Sterile products → different facility class and validation burden; excluded from the first plan.
- Multi-country regulatory workflows → Uganda first; data model is jurisdiction-ready.
- Credit/financing for buyers → working-capital risk; later with a lender.

## 6. Success measures for the MVP (12 months)

| Measure | Target | Why |
|---|---|---|
| Forecast accuracy (WAPE) on the made products, monthly, region level | ≤ 25 % by month 9 | Good enough to plan production runs |
| Share of first batch pre-sold through aggregated orders | ≥ 60 % before production starts | The core thesis: produce against real orders |
| Gross margin per pack on own-brand products | Positive after contract manufacturing, freight, registration amortisation | Proves the unit economics |
| Recall drill: time to list every buyer of a batch | < 15 minutes | Traceability works |
| Connected demand sources | ≥ 150 outlets (Rush Care + partners) with signed data agreements | Forecast has signal |

Targets are proposals for the owner to confirm.

## 7. Key risks

| Risk | Effect | Mitigation |
|---|---|---|
| Product registration time with NDA/the new Authority | Revenue later than planned | Start dossiers in month 1; pick products already registered by the partner (licensing-in) where possible |
| Partner manufacturer capacity or quality | Late or failed batches | Audit the partner (QA visit + EAC/NDA GMP status), second partner shortlisted |
| Price competition from imports | Thin margins | Pick molecules where local production, freight or shortage gives an edge; the forecast ranks by margin, not volume |
| Data access (pharmacies won't share) | Weak forecast | Value exchange: free Rush Care features for consented data; anonymise and aggregate |
| Regulatory change (2026 Act) | Rework of licences and records | Jurisdiction rules in data, not code; regulatory liaison owns a change log |
| Working capital | Cash crunch between paying the manufacturer and getting paid | Pre-orders with deposits; staged production runs; scenario model in 07 |
