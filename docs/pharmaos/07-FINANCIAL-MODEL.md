# PharmaOS — Financial feasibility model (v0.1)

Workbook: [`model/pharmaos-financial-model.xlsx`](model/pharmaos-financial-model.xlsx). It has 850 formulas and was recalculated in LibreOffice with zero errors. Edit only the blue-on-yellow cells in `Assumptions`.

> **Every number below is a placeholder estimate, not a quote, a contract or an actual.** No supplier price, equipment specification or production capacity in this model comes from a supplier. Each input has a status label: `ESTIMATE`, `NEEDS QUOTE`, `VERIFY` or `USER BRIEF`. The model shows how the business *behaves* under stated assumptions; it is not a forecast until the inputs are replaced.

## 1. The honest headline

**An own GMP pharmaceutical plant is not fundable with $0.5M–$2M.** A solid-oral-dose GMP facility needs a qualified building, HVAC with cleanroom grades, a purified water system, process equipment, a QC laboratory, validation and a quality team before the first sellable batch, plus months of registration time. Public reporting on East African plants suggests budgets many times larger than $2M (VERIFY with real quotes before anyone relies on this). So the model assumes:

1. **Years 1–5: asset-light.** We contract-manufacture own-brand generics with a GMP-certified Ugandan partner, coordinate other manufacturers' output, source materials, distribute, and sell software.
2. **Own plant: a separate later decision.** It is a separate raise, made when the demand data and the contract-manufacturing margins justify it. The equipment-planning module (`08-ROADMAP-MVP.md` §6) collects the real quotes that decision needs.

## 2. Results under the placeholder assumptions

| Metric (USD) | S1 $500k | S2 $1M | S3 $2M |
|---|---|---|---|
| Capex at start | 120,000 | 320,000 | 685,000 |
| Initial inventory | 60,000 | 150,000 | 350,000 |
| Revenue Y1 | 44,000 | 907,000 | 2,255,000 |
| Revenue Y3 | 700,100 | 2,332,810 | 5,781,870 |
| Revenue Y5 | 1,527,986 | 4,861,587 | 12,081,776 |
| Gross margin Y3 | 28.3% | 24.5% | 23.9% |
| EBITDA Y1 | (160,700) | (224,700) | (297,000) |
| EBITDA Y3 | (55,770) | 42,703 | 421,460 |
| EBITDA Y5 | 118,509 | 548,601 | 1,762,498 |
| **Break-even year (EBITDA > 0)** | **Y4** | **Y3** | **Y2** |
| Lowest cash balance | (65,759) | 67,431 | 506,805 |
| Extra funding needed | **65,759** | 0 | 0 |
| Cumulative net income Y1–Y5 | (317,607) | 4,017 | 1,410,191 |

What this says:

- **$500k is too thin.** It runs out of cash in Y3 before reaching break-even. It works only if trimmed to software, coordination and procurement first, with distribution and own-brand products added from cash flow.
- **$1M is the minimum workable scenario.** It breaks even in Y3, but the cash low point (~$67k) leaves almost no buffer against a registration delay.
- **$2M is the comfortable scenario.** It has buffer for one failed or delayed product registration and for a second partner.
- **Gross margin is low (~24–28%)** because distribution of third-party products dominates revenue. The profit comes from own-brand products, coordination fees and software. Watch the mix, not the top line.

## 3. Revenue streams and unit economics (placeholders)

| # | Stream | Volume unit | Price / rate | Gross margin | Gross profit per unit | Starts |
|---|---|---|---|---|---|---|
| 1 | Own-brand generics (contract manufactured) | pack | $1.50 | 30% | $0.45 | Y2 (registration lead time) |
| 2 | Manufacturing coordination fee | $ of partner output | 4% | 90% | 3.6% of value | Y1 |
| 3 | Procurement commission | $ of purchases | 5% | 80% | 4% of value | Y1 |
| 4 | B2B distribution (third-party) | $ of sales | 100% | 12% | 12% of value | Y1 (Y2 at $500k) — needs a wholesale licence |
| 5 | PharmaOS SaaS | subscriber / yr | $6,000 | 80% | $4,800 | Y2 |
| 6 | Rush Care subscriptions | shop / yr | $120 | 75% | $90 | Y1 |
| 7 | Demand intelligence reports (aggregated, consented) | contract | $10,000 | 70% | $7,000 | Y2 |
| 8 | Regulatory and dossier services | project | $8,000 | 50% | $4,000 | Y1 |
| 9 | Implementation and validation services | project | $15,000 | 45% | $6,750 | Y2 |
| 10 | Automation and equipment integration | project | $40,000 | 35% | $14,000 | Y3 (Y4 at $500k) |

The volumes for each scenario and the growth rates are in the workbook. What each input still needs before it is real:

- **#1:** partner quote per pack (conversion + materials + packaging + QC), the registration timeline, and a price check against wholesale price lists.
- **#2–3:** signed agreements that name the fee basis.
- **#4:** a wholesale licence and supplier terms.
- **#5–9:** at least three letters of intent before counting them.

## 4. Capex and opex (placeholders)

Capex lines: warehouse GDP fit-out, cold chain, vehicles, IT hardware, registration dossiers and fees, and tech transfer and validation batches. Every line is `NEEDS QUOTE` or `ESTIMATE`.

Opex lines: staff, premises, cloud and AI, QA and regulatory, sales, admin. They grow 15% a year.

The staff line ties to the team plan in `08-ROADMAP-MVP.md` §5.

## 5. Method and simplifications

- Annual periods Y0 (funding and capex) to Y5. Revenue for a stream = volume × price, grown from its start year.
- Working capital = the larger of the initial inventory and 15% of revenue.
- Straight-line depreciation over 5 years.
- Tax is 30% on positive EBIT with no loss carry-forward. This is conservative; VERIFY Uganda's corporate tax rate and any manufacturing incentives.
- Not modelled yet:
  - Debt and interest.
  - Grants. Don't count them until awarded.
  - FX movement.
  - Customer credit losses.
  - VAT timing.
  - Seasonality.
  - Monthly cash, which will be lumpier than annual cash.
- Next model version: a monthly cash flow for Y1–Y2, built from signed quotes.

## 6. What turns this into a real model

1. Contract-manufacturing quotes from at least two GMP-certified Ugandan partners for 3–5 candidate products, chosen by PharmaAI's opportunity score and a pharmacist's review.
2. NDA/NDHPA registration fees and timelines (VERIFY).
3. A warehouse lease quote and a GDP fit-out quote.
4. A salary survey for the roles in the team plan.
5. Letters of intent from pharmacies, wholesalers and manufacturers for the service streams.
6. A tax advisor's review of the rate, VAT on medicines, and incentives.
