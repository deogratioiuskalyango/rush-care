# PharmaOS blueprint (v0.1)

This folder answers the "AI-native pharmaceutical manufacturing and production network" brief.

These documents set out the architecture, scope, regulatory assumptions and financial feasibility. The owner approved ADR-003 on 2026-12-14 and the build started: see [PHASES.md](PHASES.md).

| # | Document | Brief §13 item |
|---|---|---|
| 01 | [PRD](01-PRD.md) | 1. PRD; 10. MVP scope (§5) |
| 02 | [Business and technical architecture](02-ARCHITECTURE.md) | 2. Architecture; 3. Module breakdown (§4); AI agents (§7) |
| 03 | [Data model and ERDs](03-DATA-MODEL.md) | 4. Database schema |
| 04 | [API architecture](04-API.md) | 5. API |
| 05 | [Roles and permissions](05-ROLES-PERMISSIONS.md) | 6. Roles matrix |
| 06 | [Regulatory compliance matrix](06-REGULATORY-MATRIX.md) | 7. Regulatory |
| 07 | [Financial model](07-FINANCIAL-MODEL.md) + [workbook](model/pharmaos-financial-model.xlsx) | 8. Financial feasibility |
| 08 | [Roadmap, MVP plan, team, equipment planning](08-ROADMAP-MVP.md) | 9. Milestones; 10. MVP; team; equipment module |
| ADR | [ADR-003](../decisions/ADR-003-pharmaos-platform.md) | Platform decision |

## How it relates to Rush Care

Rush Care (the shop counter and online store in this repo) stays as it is. Its job in the bigger plan is to be the demand sensor: consenting shops send aggregated sales data to PharmaOS, and PharmaOS sends recall notices back. PharmaOS will be a separate set of services (ADR-003).

## Labels used everywhere

- **VERIFY**: a regulatory or tax point taken from secondary sources. Must be checked against the primary text with an advisor.
- **ESTIMATE**: a placeholder assumption. It is not a fact.
- **NEEDS QUOTE**: must be replaced by a written supplier quotation.
- **NEEDS PHARMACIST REVIEW**: clinical or product content not yet signed off.
- **DEMO**: demonstration records. These are flagged `is_demo` and badged in the UI, and are never presented as real production data.

## Decisions the owner needs to make

1. ~~Approve ADR-003~~ **Approved 2026-12-14.**
2. Approve the strategy of contract manufacturing first, with no own plant in the 5-year model.
3. Choose the capital scenario to plan around. $500k runs short of cash in the placeholder model; $1M is the minimum workable.
4. ~~Parallel or after Rush Care Phase 3~~ **Parallel: P1 started 2026-12-14.** Build plan: [PHASES.md](PHASES.md). **Paused after P1 (complete 2026-12-15) on 2026-12-16** until Rush Care has pilot shops (see `../STRATEGY-MOAT.md`).
5. Name the responsible pharmacist and the pharmacy-law, tax and data protection advisors.
6. Give the shortlist of candidate manufacturing partners to approach.
