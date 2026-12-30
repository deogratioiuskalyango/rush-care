# PharmaOS — Business and technical architecture (v0.1)

Read with `01-PRD.md`. Decisions here are summarised in `docs/decisions/ADR-003-pharmaos-platform.md`.

## 1. Business architecture: how value flows

```mermaid
flowchart LR
  subgraph Demand["Demand edge"]
    RC[Rush Care counter shops] -->|consented, aggregated sell-through| AI
    PH[Partner pharmacies / hospitals / wholesalers] -->|orders + stock reports| AI
  end
  AI[PharmaAI<br/>forecast · shortage · make-next] --> PLAN[Planning<br/>production + purchase plans]
  PLAN -->|production order| MFG[Contract manufacturer<br/>later: own plant]
  PLAN -->|RFQ / PO| SUP[API, excipient,<br/>packaging suppliers]
  SUP -->|materials + CoA| MFG
  MFG -->|released batches| WH[Warehouse<br/>quarantine → release]
  WH -->|FEFO dispatch| BUY[Licensed buyers<br/>pharmacies · wholesalers · institutions]
  BUY -->|sell-through| AI
```

Where the company earns (see `07-FINANCIAL-MODEL.md`): margin on own-brand products, coordination fees from manufacturers, procurement commission, distribution margin, software subscriptions, and later automation services.

## 2. System context

```mermaid
flowchart TB
  subgraph Users
    W[Web app: React + TypeScript<br/>exec · planning · QA · procurement · trade]
    M[PharmaMobile: Expo<br/>warehouse · receiving · ordering]
  end
  subgraph Core["PharmaOS Core (Laravel 13 API)"]
    ID[Identity, orgs, facilities, RBAC]
    AUD[Audit trail + e-signatures]
    DOC[Document control]
    MOD[Modules: products · planning · MES · QMS · WMS · procurement · trade]
    EV[Domain events → outbox → queue]
  end
  subgraph AIsvc["PharmaAI (Python, separate deploy)"]
    FC[Forecast service]
    AG[Agent runtime + tool gateway]
    RAG[Document retrieval index]
  end
  subgraph Industrial["PharmaRobotics edge (later)"]
    GW[Edge gateway: OPC UA client · MQTT broker]
    PLC[PLC / SCADA — validated, owned by the plant]
  end
  RCX[Rush Care (Botble + MySQL)] -->|signed data feed API| Core
  W & M --> Core
  Core <-->|authenticated REST + events| AIsvc
  PLC -->|read-only telemetry| GW -->|MQTT over TLS| Core
  Core --> PG[(PostgreSQL)]
  Core --> RD[(Redis: queue, cache, locks)]
  GW --> TS[(Time-series: TimescaleDB)]
  Core --> OBJ[(Object storage: documents, images, encrypted)]
```

## 3. Stack decisions (proposed)

| Concern | Choice | Why | Alternative considered |
|---|---|---|---|
| Core API | **Laravel 13 (PHP 8.4)**, a new service, not inside Botble | Team already works in Laravel; Botble is a CMS and would fight a GMP data model | Extend Rush Care Botble app: rejected, couples a CMS to validated records |
| Database | **PostgreSQL 16** (+ TimescaleDB extension for telemetry) | Row-level security for multi-tenant isolation, strong constraints, JSONB for specs, partitioning for audit/telemetry | MySQL (Rush Care uses it): no RLS, which matters more here |
| Queue/cache | Redis + Laravel Horizon | Already known | — |
| Web front end | React + TypeScript + Tailwind, Vite, TanStack Query | Brief asks for it; dense data tables and real-time views | Blade/Livewire: fine for forms, weak for planning boards |
| Mobile | Expo (React Native), SQLite offline store, camera barcode scanning | Warehouse floors lose signal; same TS skills as web | — |
| AI services | Python 3.12, FastAPI, scikit-learn / LightGBM or XGBoost, statsmodels; PyTorch only when a model needs it | Time-series on small data favours classical + boosted models | Deep models first: not enough data yet |
| LLM | Behind a provider interface; default Claude models; retrieval over our own documents | Command Centre answers must cite our data | Fine-tuning: not needed for MVP |
| Industrial | OPC UA (client via open62541 or asyncua), MQTT 5 (EMQX or Mosquitto) at the edge, Sparkplug B topic convention, ROS 2 only where a robot needs it | Vendor-neutral, works with third-party machines | Proprietary SCADA connectors: lock-in |
| Files | S3-compatible object storage, server-side encryption, signed URLs | CoAs, batch records, dossiers | — |
| Hosting | Start: managed cloud region with data-residency check (VERIFY Uganda DPPA rules on cross-border transfer); later local DC for plant edge | Personal and health data rules; plant must work if the internet drops | — |

Rush Care stays on Botble + MySQL. It connects to PharmaOS through a **signed, consented data-feed API** only (no shared database).

## 4. Module breakdown

Each module owns its tables, API routes, permissions and tests. Modules talk through service interfaces and domain events, never through each other's tables.

| # | Module | Owns | Publishes events | Phase |
|---|---|---|---|---|
| 1 | Core / Enterprise admin | orgs, companies, facilities, users, roles, permissions, settings, audit, e-signatures | `UserSigned`, `RecordAmended` | MVP |
| 2 | Document control | controlled documents, versions, approvals, training acknowledgements | `DocumentEffective` | MVP |
| 3 | Product master | molecules (APIs), excipients, dosage forms, products, packs, registrations, specs, BOM headers | `ProductRegistered` | MVP |
| 4 | Demand & intelligence (PharmaAI) | demand sources, consents, observations, forecasts, recommendations | `ForecastPublished`, `ShortageFlagged` | MVP |
| 5 | Planning | production plans, MRP runs, planned orders | `PlanApproved` | MVP |
| 6 | Manufacturing (PharmaMES) | production orders, batches, master/batch records, yields, costs; work orders and equipment schedule later | `BatchCompleted` | MVP (contract), later (own) |
| 7 | Quality (QMS) | deviations, CAPA, change control, OOS, lab samples/results, batch disposition, complaints, recalls | `BatchDispositioned`, `RecallOpened` | MVP (light) |
| 8 | Warehouse (WMS) | locations, lots, stock movements (append-only), status (quarantine/released/rejected), counts | `StockReleased` | MVP |
| 9 | Procurement | suppliers, qualification, RFQs, quotes, POs, receipts, supplier scorecards | `MaterialReceived` | MVP |
| 10 | Trade (B2B) | buyer accounts + licences, price lists, agreements, orders, dispatches, deliveries, invoices | `OrderDispatched` | MVP |
| 11 | Equipment & automation (PharmaRobotics) | equipment register, qualification (IQ/OQ/PQ), maintenance, telemetry tags, alarms | `AnomalyDetected` | Later |
| 12 | Finance | costing, margins, revenue streams; export to accounting | — | MVP (reports), later (ledger) |

## 5. Key flows

**Forecast → production:** observations (sell-through, orders, stock) → weekly forecast job → `ForecastPublished` → planner reviews the make-next ranking → production plan (draft) → pharmacist + finance approve (e-signature) → production order sent to the partner → expected batch created → materials MRP → RFQs/POs.

**Batch to market:** partner completes batch and its QA releases it → CoA and batch record uploaded → our QA reviews → **our responsible pharmacist signs disposition for distribution** → stock status `released` → FEFO allocation to orders → dispatch with batch numbers → delivery proof.

**Recall:** recall opened on batch X → system lists every dispatch, buyer and quantity of X (and Rush Care shops via the bridge) → notifications through the messaging provider → returns recorded → effectiveness check → close with signature.

## 6. Data integrity and audit

- Every GMP table has `created_by`, `created_at` (UTC), `version`; changes write a row to `audit_events` (who, when, what, old → new, reason). Audit rows are insert-only (DB grant + trigger) and hash-chained per entity so tampering is detectable.
- E-signature = user re-enters password (or passkey) + chooses meaning (`approved`, `reviewed`, `released`, `rejected`) + optional comment; stored with record hash. Signature manifestation shows name, date/time, meaning.
- Time from server clock (NTP), stored UTC, displayed Africa/Kampala.
- Retention per record type, set in the regulatory matrix; nothing GMP-relevant is hard-deleted.
- Computerised-system validation: risk-based (GAMP 5 categories), URS → risk assessment → test evidence per release for GMP modules. See `06-REGULATORY-MATRIX.md`.

## 7. AI agent architecture

All agents run in the PharmaAI service and act **only through a tool gateway** in Core. The gateway checks the agent's role, logs every call, and refuses any tool marked `human_only`.

| Agent | Reads | Can do on its own | Needs a human to approve |
|---|---|---|---|
| Demand forecasting | observations, product master | Run forecasts, publish draft forecast | Publishing as the planning baseline |
| Manufacturing planning | forecasts, stock, capacity, costs | Draft production plans and scenarios | Approving a plan, placing a production order |
| Procurement intelligence | suppliers, quotes, POs, lead times | Draft RFQs, compare quotes, flag risk | Sending an RFQ, awarding, qualifying a supplier |
| Inventory optimisation | stock, expiries, orders | Suggest reorder points, transfers, allocations | Executing transfers/allocations |
| Production monitoring | batch records, yields, telemetry (later) | Flag anomalies, open draft deviations | Classifying a deviation, any process change |
| Quality documentation assistant | SOPs, specs, deviations | Draft SOP text, CAPA wording, summaries (marked AI-drafted) | Approving any controlled document |
| Predictive maintenance | telemetry, maintenance history | Predict failure risk, draft work orders | Scheduling downtime |
| Distribution optimisation | orders, routes, stock | Propose allocation and routes | Confirming allocation when supply is short |
| Financial intelligence | costs, revenue | Reports, margin analysis | — (read-only) |
| Regulatory documentation assistant | dossiers, guidance library | Draft dossier sections and checklists | Any submission to a regulator |

Every recommendation is stored as a `recommendation` record with: inputs (query + data snapshot ids), method, assumptions, confidence (interval or score), limitations, model version, and the human decision taken on it. The Command Centre shows these fields next to every answer; an answer with no cited data is not shown.

**Never:** agents write PLC set-points, release batches, sign records, change master records, or send regulatory submissions.

## 8. Industrial layer (later phases)

- Edge gateway per plant (industrial PC) runs the OPC UA client and MQTT broker; buffers 7 days of data if the cloud link drops.
- **Read-only by default:** OPC UA sessions use a read-only user; network segmentation per IEC 62443 zones (enterprise / DMZ / control). Writes to equipment are out of scope until a validated change control approves a specific, limited use (e.g., downloading a batch ID to a labeller).
- Computer-vision inspection (label/print verification, blister fill) runs at the edge on approved images; its verdict is advisory until the method is validated, then it becomes a recorded in-process check with human review of rejects.
- Each machine in the equipment register records manufacturer, model, capacity, utilities, automation interfaces, quotation, maintenance, GMP suitability and validation state, each with a source (`quote`, `datasheet`, `estimate`). Empty until real data arrives — no invented specs.

## 9. Multi-tenancy and security

- Tenants: our company and partner organisations (manufacturers, suppliers, buyers). Each row has `org_id`; PostgreSQL RLS policies enforce it; Laravel sets `app.current_org` per request. Cross-org data (an order between buyer and us) is shared by explicit relationship rows.
- AuthN: email + password + TOTP/passkey for GMP roles; SSO later. Sessions expire after inactivity (configurable per role).
- AuthZ: roles → permissions (see `05-ROLES-PERMISSIONS.md`); segregation of duties enforced (the person who records a batch can't release it).
- Secrets in a vault/env, never in code; field-level encryption for personal and health data; signed URLs for files.
- Backups: daily, encrypted, restore-tested monthly; audit trail included.
