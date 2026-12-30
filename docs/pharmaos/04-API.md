# PharmaOS — API architecture (v0.1)

## 1. Style

- REST + JSON over HTTPS, base `/api/v1`. Versioning is in the path; breaking changes go to `/v2` and `/v1` stays supported for at least 6 months.
- Resource names are plural nouns (`/batches/{id}`). Actions that change state with meaning are explicit sub-resources: `POST /batches/{id}/disposition`, not a PATCH on `status`.
- IDs are UUID v7. Clients may send `Idempotency-Key` (or a client-generated `id`) on every POST; the server returns the original result on a repeat.
- Pagination is cursor-based (`?cursor=…&limit=50`), returning `next_cursor`.
- Filtering uses `?filter[status]=released&filter[product_id]=…`; sorting uses `?sort=-exp_date`.
- Errors use RFC 9457 problem+json: `type`, `title`, `status`, `detail`, `errors{field:[…]}`, `trace_id`.
- Money is `{ "amount_minor": 1250000, "currency": "UGX" }`, never a float. Quantities are `{ "value": "12.500", "uom": "kg" }`; the value is a string to keep decimals exact.
- Times are ISO 8601 UTC with a `Z` suffix.
- OpenAPI 3.1 spec lives in the repo and is generated from the request/resource classes; CI fails when the spec and code differ.

## 2. Authentication and authorisation

| Client | Auth |
|---|---|
| Web app | Laravel Sanctum SPA session cookie + CSRF; MFA for GMP roles |
| Mobile | Sanctum personal access token per device, bound to the device id; revocable; 30-day expiry |
| Outlet data feeds (Rush Care bridge, partner pharmacies) | Per-source ingest key `ds_<source id>.<secret>` as a Bearer token; only its SHA-256 is stored; rotating revokes the old key; refused without valid consent (built in P1) |
| Partner systems (manufacturer ERP, wholesaler) | OAuth 2.0 client credentials, scoped (`orders:read`…), mTLS optional (later) |
| PharmaAI service → Core | Service token with **agent scopes only**; each call carries `X-Agent` and the end-user id it acts for |
| Webhooks out | HMAC-SHA256 signature header `X-PharmaOS-Signature`, timestamp, 5-minute tolerance |

Each request resolves `org_id` and `facility_id` from the token or membership and sets the PostgreSQL session variable used by RLS. Policies then check the permission (`batches.disposition`) and segregation of duties.

**E-signature endpoints** need re-authentication in the same request:

```http
POST /api/v1/batches/{id}/disposition
{
  "decision": "released",
  "meaning": "released_for_distribution",
  "comment": "CoA and BMR reviewed; within spec",
  "signature": { "password": "…" }   // or { "webauthn": {…} }
}
→ 201 { "signature_id": "…", "record_hash": "…", "signed_at": "…" }
```

## 3. Endpoint map (MVP)

| Area | Endpoints |
|---|---|
| Core | `GET /me`, `GET/POST /organisations`, `/facilities`, `/users`, `/roles`, `/licences`, `GET /audit-events?entity=…` |
| Documents | `/documents`, `/documents/{id}/versions`, `POST /document-versions/{id}/submit`, `/approve` (signature), `/training-records` |
| Product | `/substances`, `/materials`, `/products`, `/packs`, `/registrations`, `/specifications`, `/boms`, `POST /boms/{id}/approve` |
| Demand | `POST /demand/observations` (batch up to 1,000; partners), `/demand-sources`, `/product-mappings`, `GET /forecasts?product_id&region` |
| Intelligence | `GET /recommendations?status=open`, `POST /recommendations/{id}/decision`, `POST /assistant/ask` (Command Centre), `GET /opportunity-scores` |
| Planning | `/production-plans`, `POST /production-plans/{id}/approve`, `POST /mrp-runs` |
| Manufacturing | `/production-orders`, `POST /production-orders/{id}/send`, `/batches`, `POST /batches/{id}/documents`, `POST /batches/{id}/disposition` |
| Quality | `/deviations`, `/capas`, `/change-controls`, `/samples`, `/test-results`, `/complaints`, `/recalls`, `GET /recalls/{id}/trace` |
| Warehouse | `/locations`, `/lots`, `POST /stock-movements` (batch, idempotent), `GET /stock?filter[status]=released`, `/stock-counts`, `POST /allocations/fefo` |
| Procurement | `/suppliers`, `/rfqs`, `POST /rfqs/{id}/send`, `/quotes` (file required), `/purchase-orders`, `POST /purchase-orders/{id}/approve`, `/goods-receipts` |
| Trade | `/buyers`, `/price-lists`, `/sales-orders`, `POST /sales-orders/{id}/submit`, `/approve`, `/dispatches`, `/deliveries`, `/invoices`, `/payments` |
| Reports | `GET /reports/{name}?format=json|csv|pdf` (stock expiry, margin by product, forecast accuracy, recall readiness) |

## 4. Mobile sync

Same rules as Rush Care's counter, so the team learns one pattern:

- `POST /sync/push`: an array of events (`stock_movement`, `goods_receipt`, `count_line`, `delivery`), each with a client UUID v7. The server inserts with "on conflict do nothing" and returns per-event `accepted | duplicate | flagged(reason)`. A recorded physical event is never rejected; problems are flagged for review.
- `GET /sync/pull?since=<cursor>`: changed reference data (lots, locations, orders assigned to the user) for the user's facility only.

## 5. Events and webhooks

Domain events are written to an `outbox` table in the same transaction, then published to Redis streams. Consumers are idempotent.

| Event | Consumers |
|---|---|
| `demand.observations.received` | PharmaAI ingest |
| `forecast.published` | Planning UI, notifications |
| `batch.dispositioned` | Warehouse (status), Trade (availability) |
| `recall.opened` | Trade (trace), messaging, Rush Care bridge webhook |
| `stock.below_reorder` | Procurement agent |
| `order.dispatched`, `order.delivered` | Buyer webhooks, invoicing |
| `anomaly.detected` (later) | QA inbox, maintenance |

Outbound webhooks are retried with exponential backoff for 24 h, then dead-lettered and shown in admin.

## 6. Rush Care bridge

Rush Care (Botble/MySQL) pushes **aggregated, consented** sell-through, never patient data:

```http
POST /api/v1/demand/observations
Authorization: Bearer ds_<source id>.<secret>
{
  "observations": [          // the key identifies the source (one per consenting shop)
    { "id": "<uuid7>", "external_code": "AMOX-500-CAP", "external_name": "Amoxicillin 500mg caps",
      "period_start": "2026-11-01", "period_end": "2026-11-07",
      "qty_sold": 420, "qty_on_hand": 60, "stockout_days": 1, "uom": "capsule" }
  ]
}
```

Response: per-row `accepted | duplicate | duplicate_period | rejected (problems[])`, plus a summary. The contract fixture is `pharmaos/core/tests/fixtures/rushcare-bridge/observations.json`.

Recalls flow back: `recall.opened` → webhook to Rush Care → Rush Care marks matching batches `recalled`, and the counter blocks them (an existing Rush Care rule).

## 7. AI service contracts

Core → PharmaAI (internal network only):

- P1 (built): `POST /v1/forecast` `{ horizon, series[{key, values[], season_length?}] }` → per series `{status, method, p10/p50/p90, wape, bias, backtest[], assumptions[], limitations[], model_version}`, synchronous. Core stores each call as an append-only `forecast_runs` row with the input series.
- Later: `POST /forecast/runs` (async) with a callback `forecast.run.completed`, once Core has a queue worker.
- `POST /assistant/answer` `{ user_id, question, permissions[], conversation_id }` → `{ answer, citations[{entity, id, snapshot_id}], recommendations[], confidence, limitations }`. Core strips any answer with no citations.

PharmaAI → Core (tool gateway, `POST /agent-tools/{tool}`):

- Allowed tools are read queries and draft creation only, for example `query_stock`, `query_demand`, `draft_rfq`, `draft_deviation`, `draft_production_plan`, `create_recommendation`.
- Tools flagged `human_only` (send, approve, sign, release, change master data, write to equipment) return `403 agent_forbidden` and are logged.

## 8. Industrial gateway (later)

- Edge → Core: MQTT 5 over TLS with per-device certificates, Sparkplug B payloads, topics `spBv1.0/<org>/<facility>/DDATA/<edge>/<device>`.
- Core ingests into Timescale, then runs alarm and anomaly rules.
- **No command topics are subscribed by equipment from PharmaOS.** Any future write path needs a validated change control, a dedicated topic with an allow-list of tags, an operator confirmation at the HMI, and an interlock that the PLC enforces, not the software.

## 9. Limits and observability

- Rate limits per token: 600 requests/min standard, 60/min for `/assistant/*`, 10/min for login.
- Request logs with `trace_id`; OpenTelemetry traces across Core and PharmaAI; error tracking; uptime checks.
- Admin screen for failed webhooks, flagged sync events and refused agent calls.
