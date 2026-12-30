# Rush Care (DawaDesk) — moat strategy and build-order review

Version 0.1 · 16 Dec 2026 · For the owner. Plan changes from this review are already in `PRD.md`, `PHASES.md`, `INTERVIEWS.md`, `HUMAN-TASKS.md` and `pharmaos/PHASES.md`.

Labels: **VERIFY** means check against a primary source. **TEST** means the interviews or pilot decide it.

## 1. Where things stand (honest)

| Built | Not built |
|---|---|
| Storefront theme, Pesapal checkout, COD (ADR-002) | Rush Care Phase 0–5: counter, offline sales, attendant PINs, cash count, **evening summary**, expiry/recall blocking |
| PharmaOS P1 (complete): core, RLS, audit, e-signatures, documents, product master, demand ingest, forecasting service, web shell with Command Centre | 10 owner interviews (0 logged) |
| | Any paying or piloting shop |

The product the PRD sells ("know what happened in your shop today") does not exist yet. The two things built so far both sit **downstream** of it:
- The storefront competes with every online pharmacy.
- PharmaOS needs Rush Care shops for its demand data. Its P1 exit check needs 50 outlets sending data.

Right now the plan has no moat, because nothing proprietary has been collected yet. Code isn't a moat: a funded competitor can copy it in months.

## 2. The competitive picture

- **Maisha Meds** is the incumbent:
  - It gives drug shops, pharmacies and clinics a free, offline-capable Android POS and inventory app.
  - It is grant-funded. One aggregator reports USAID DIV Stage 3 funding (VERIFY).
  - It reports 1,200+ facilities across five countries ([job listing](https://startup.jobs/program-manager-maisha-meds-8239912)) and aims for 7,500 by late 2026.
  - In 2026 it was hiring to launch a **reimbursement programme in Uganda** ([Program Manager](https://jobs.ffwd.org/companies/maisha-meds/jobs/76618556-program-manager), [Expansion Manager](https://www.shortlist.net/jobs/4691)). That pays shops to record sales in its app, which makes it stickier than free.
- **Small local players** exist, such as yoKapo, a remote drug-shop management web app reported at UGX 100,000/month for a medium shop ([Monitor](https://monitor.co.ug/uganda/business/prosper/digitising-smes-through-web-apps-4355018)). There are also generic POS products. None is shown to dominate (VERIFY).
- **Government traceability:**
  - The Ministry of Health is moving to GS1 tracking from manufacturer to user, but it was at "warehouse level" in 2025 ([Nile Post](https://nilepost.co.ug/health/253472/ministry-of-health-moves-to-digitally-track-medicines-and-curb-drug-theft)).
  - The NDA runs IRIMS for licensing and registration.
  - Both are **opportunities**: a shop system that is ready for traceability and inspection becomes more valuable as these roll out (VERIFY scope and timing).

**Implication:** Rush Care cannot win as "pharmacy POS". It wins only if it is the **owner's** tool, not the attendant's. Maisha's funders measure patients served and programme outcomes. Rush Care is built around the owner's money and licence. A grant-funded app has little reason to build anti-theft surveillance of attendants, cash-variance alerts or a paid owner relationship. That is the counter-position.

## 3. Moat candidates, scored for a solo-founder start

Scale: 1 (weak or slow) to 5 (strong or fast).

| Moat | Mechanism | Strength once built | Time to build | Verdict |
|---|---|---|---|---|
| **A. Switching cost from history** | Months of ledger, cash counts, credit book and records that are ready for inspection. Leaving means losing the evidence. | 4 | Starts day 1 of a pilot | **Primary.** Build it into Phases 1–4. |
| **B. Counter-positioning vs free POS** | Owner-side features a grant-funded attendant tool won't prioritise: cash variance, per-attendant accountability, the evening summary with "money found". | 3 | Phases 2–3 | **Primary.** This is the pitch. |
| **C. Trust brand among pharmacist-owners** | Built by a pharmacist. Clinical content signed off. Never sells their data without consent. | 3 | Slow, compounding | **Primary.** It costs only discipline. |
| **D. Curated medicine master list** | A pharmacist-reviewed list with drug classes, antimicrobial flags and local names mapped to generic, strength and pack (NDA registration numbers once the register is obtained, Human task 19). It gets better with every shop that onboards. | 3 | Phase 1 onward | **Secondary.** It is cheap, and PharmaOS needs it anyway. |
| **E. Distribution channel** | Sell through people who already influence many shops: supervising pharmacists, drug-shop associations, wholesalers' sales reps (VERIFY which exist and how they work). | 4 | After the pilot | **Primary for growth.** Interviews must find it. |
| **F. Data network effects** | Benchmarks ("your cash variance vs similar shops"), shortage alerts, demand data for PharmaOS. | 5 | Needs density, likely hundreds of consenting shops in a region (ESTIMATE) | **Later.** Don't build until density exists. |
| **G. Regulatory readiness** | Inspection pack, controlled-drugs register, recall blocking; later, a GS1/traceability bridge. | 3 | Phase 4; traceability later | **Secondary.** Becomes primary if NDA mandates digital records (VERIFY). |
| H. Storefront / own brand | Consumer channel | 1 | — | Not a moat; keep it, don't invest more before the pilot. |
| I. PharmaOS manufacturing | Margin and supply control | 5 | Years, capital | It is the destination, but it depends on F and E. |

**The flywheel, in order:**
1. B wins the shop.
2. A keeps it.
3. C plus E bring the next shop cheaply.
4. Density switches on F.
5. F feeds PharmaOS (I).

Each step needs the one before it. Building I first doesn't make F or E happen.

## 4. Biggest risks to the moat

1. **Double entry.** If a shop joins Maisha's reimbursement programme, will it run two systems? If not, Rush Care loses that shop. TEST in interviews; see the new questions.
2. **Owners want control but not to pay.** The pilot decides with a deposit. Don't count on goodwill.
3. **The founder's time is split** across storefront, PharmaOS and Rush Care. All three are now in progress; none is with customers.
4. **Attendant sabotage.** A tool that watches attendants gives them a reason to "forget" to use it. Mitigation: unrecorded-sale detection (stock counts vs sales), and making the counter faster than the paper book.
5. **Data promises.** Selling or sharing shop data without clear consent would destroy C instantly. The consent design already in PharmaOS T6 is right; keep it.

## 5. What changes in the plan

These are the decisions this review recommends. They are written into the files named.

1. **Build order** (`PHASES.md`, `pharmaos/PHASES.md`):
   - Rush Care Phases 0 → 3 come next, as a thin slice. The goal is the evening summary running in Rush Care Pharmacy itself.
   - Then Phase 4 safety, and Phase 5 pilot readiness.
   - PharmaOS pauses now that P1 is complete (T8 landed 15 Dec); P2 waits.
   - The storefront gets fixes only.
   - Resume PharmaOS when Rush Care Phase 6 passes its gate or 20 shops have consented to share data.
2. **Concierge test before code is finished** (`HUMAN-TASKS.md` #20):
   - For two weeks in Rush Care Pharmacy, write the evening summary by hand from the sales book and cash count, and send it on WhatsApp.
   - If the owner (you) doesn't read it daily, other owners won't either.
   - It also gives the exact wording for the template.
3. **Interviews test the moat, not just the pain** (`INTERVIEWS.md`):
   - New columns: current tool and whether the shop is in any reimbursement programme; willingness to run two systems; who influences many shops; a deposit or a referral.
4. **Moat features in existing phases** (`PHASES.md`): none of these adds a phase.
   - Phase 1: master list keeps NDA registration number and local names (D).
   - Phase 3: "Money found" line in the evening summary (B). It shows variance caught, expired stock blocked and credit collected, quantified in UGX.
   - Phase 3: unrecorded-sale check (stock count vs sales) (risk 4).
   - Phase 4: one-tap "inspection pack" PDF (A, G).
   - Phase 6: moat metrics, as listed under item 6 below.
5. **Pricing** (`PRD.md` §8):
   - Keep the PRD prices as the starting point, but TEST two alternatives in interviews.
   - Alternative 1: setup fee waived on annual prepay.
   - Alternative 2: first month free; if the summary doesn't show money found in 30 days, the second month is free too.
   - A UGX 300,000 setup fee against a free incumbent is the steepest step in the funnel.
6. **Moat metrics** (`PRD.md` §7):
   - Months of ledger history per shop.
   - Shops lost per month.
   - Share of new shops that came by referral or channel.
   - Shops per district (density).
   - Consenting shops (for PharmaOS).

## 6. What would prove this wrong

- Most interviewed owners are happy on a free tool and won't run two systems. Then pivot Rush Care to a **paid owner layer**. One option is a summary built from photos of the sales book and a cash count, with no counter app (TEST). Another is to stop.
- Owners don't read the concierge summary. Then the core promise is wrong; rethink before building Phase 3.
- A distribution channel can't be found. Then growth is door-to-door, and Year-1 target of 100 shops (PRD §7) needs revisiting.
