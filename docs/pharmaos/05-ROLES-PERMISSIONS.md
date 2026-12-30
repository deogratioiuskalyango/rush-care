# PharmaOS — User roles and permissions matrix (v0.1)

Roles are scoped to an organisation and, where relevant, a facility. A person can hold several roles, but segregation-of-duties rules (§3) still apply per record.

Key: **F** full · **C** create/edit drafts · **A** approve or sign · **R** read · **—** no access.

## 1. Roles

| Role | Who | Org type |
|---|---|---|
| Owner / Executive | Founder, directors | self |
| System admin | IT lead | self |
| Responsible pharmacist / QA head | Licensed pharmacist who signs batch disposition and GDP matters | self |
| QA officer | Deviations, CAPA, documents | self |
| Regulatory affairs | Registrations, dossiers, licences | self |
| Demand / planning analyst | Forecasts, plans | self |
| Procurement officer | RFQs, POs, suppliers | self |
| Warehouse supervisor | Receiving, stock, dispatch | self |
| Warehouse operator | Mobile scans, counts | self |
| Sales / account manager | Buyers, orders, price lists | self |
| Finance | Costing, invoices, payments | self |
| Production manager (later) | Own plant orders, batch records | self |
| Maintenance / automation engineer (later) | Equipment, telemetry | self |
| Partner manufacturer user | Their production orders and batches with us | manufacturer |
| Supplier user | Their RFQs, quotes, POs | supplier |
| Buyer user | Their orders, deliveries, invoices, recall notices | buyer |
| Auditor (read-only, time-boxed) | Regulator or customer auditor | any |
| AI agent (service) | See §4 | system |

## 2. Matrix (MVP modules)

| Capability | Exec | Admin | Resp. pharm | QA | Reg | Plan | Proc | WH sup | WH op | Sales | Fin | Mfr partner | Supplier | Buyer | Auditor |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| Users, roles, settings | R | F | R | — | — | — | — | — | — | — | — | own org users | own | own | — |
| Audit trail | R | R | R | R | R | — | — | — | — | — | R | — | — | — | R |
| Documents (SOPs, specs) | R | — | A | C | C | R | R | R | R | — | — | shared only | — | — | R |
| Product master, BOM | R | — | A | C | C | R | R | R | — | R | R | shared only | — | catalogue | R |
| Registrations, licences | R | — | R | R | F | R | — | — | — | R | — | — | — | own licence upload | R |
| Demand data, forecasts | R | — | R | — | — | F | R | R | — | R | R | — | — | — | — |
| AI recommendations: decide | A (strategy) | — | A (quality) | — | — | A (plan) | A (procure) | A (stock) | — | A (allocation) | — | — | — | — | R |
| Production plan | A | — | A | R | R | C | R | R | — | R | A | — | — | — | R |
| Production order to partner | A | — | A | R | — | C | — | — | — | — | R | accept/update | — | — | R |
| Batch documents upload | — | — | R | C | — | — | — | — | — | — | — | C | — | — | R |
| **Batch disposition (release)** | — | — | **A** | R | — | — | — | R | — | — | — | — | — | — | R |
| Deviations, CAPA | R | — | A | C | R | — | — | C (raise) | C (raise) | C (raise) | — | C (raise, own) | — | — | R |
| Complaints | R | — | A | C | R | — | — | — | — | C | — | R (own product) | — | C | R |
| **Recall: open / close** | R | — | **A** | C | R | — | — | R | — | R | — | R | — | R (notice) | R |
| Suppliers: qualify | R | — | A | C | — | — | C | — | — | — | — | — | own profile | — | R |
| RFQ, quotes | R | — | — | — | — | — | C | — | — | — | R | — | respond | — | — |
| Purchase order approve | A (> limit) | — | — | — | — | — | C | — | — | — | A (≤ limit) | — | view own | — | R |
| Goods receipt | — | — | — | R | — | — | R | F | C | — | — | — | — | — | R |
| Stock movements, counts | R | — | R | R | — | R | R | F | C | R | R | — | — | — | R |
| Buyer accounts, price lists | R | — | R (licence check) | — | R | — | — | — | — | F | A (credit) | — | — | own | — |
| Sales orders, dispatch | R | — | R | — | — | — | — | F (dispatch) | C | F | R | — | — | C (own) | R |
| Invoices, payments | R | — | — | — | — | — | — | — | — | R | F | own | own | own | R |
| Financial reports | F | — | — | — | — | R | — | — | — | R | F | — | — | — | — |
| Equipment register (later) | R | — | R | R | — | R | C | — | — | — | R | — | quote | — | R |
| Telemetry, alarms (later) | R | — | R | R | — | — | — | — | — | — | — | — | — | — | R |

PO approval limits and credit limits are settings with no default; the owner sets them.

## 3. Segregation of duties (enforced in code)

1. The person who uploaded or recorded a batch cannot sign its disposition.
2. The author of a controlled document cannot be its only approver.
3. The person who raised a PO cannot approve it.
4. The person who counted stock cannot approve the variance adjustment for that count.
5. Recall closure needs the responsible pharmacist plus one other role (QA or Exec).
6. An auditor account is read-only, expires automatically (default 14 days), and every page they view is logged.

## 4. AI agents

Agents are service principals with scope `agent:<name>`. They have **R** on the data listed in `02-ARCHITECTURE.md` §7 and **C (draft)** on recommendations, RFQ drafts, deviation drafts, plan drafts and document drafts. They have **no A** on anything. Every draft they create is labelled "AI-drafted", and a human must open, edit or accept it before it moves on.

Answers in the Command Centre are filtered by the **asking user's** permissions: an agent never shows a user data that the user can't open directly.
