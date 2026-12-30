# ADR-003: PharmaOS is a separate platform that Rush Care feeds

- Status: **Accepted** by the owner on 2026-12-14 ("Approve ADR-003 and start PharmaOS Phase 1").
- Date: 2026-12-14
- Context docs: `docs/pharmaos/`

## Context

The owner asked to extend Rush Care into an AI-native pharmaceutical manufacturing and distribution network (PharmaOS: PharmaAI, PharmaMES, PharmaTrade, PharmaMobile, PharmaRobotics).

Rush Care is a Botble CMS + MySQL app built for shop counters, with integer UGX and offline sales. PharmaOS needs a different data model:
- GMP records
- e-signatures
- multi-organisation tenancy across manufacturers, suppliers and buyers
- decimal manufacturing quantities
- telemetry later

## Decision

1. PharmaOS is built as **new services**:
   - `pharmaos-core`: Laravel 13 on PostgreSQL 16 with RLS, plus Redis.
   - `pharmaos-ai`: Python with FastAPI.
   - `pharmaos-web`: React, TypeScript and Tailwind.
   - `pharmaos-mobile`: Expo.
   - Later: an edge gateway.

   PharmaOS code does not go inside the Botble app or the `rush-care` plugin.
2. Rush Care stays as it is: the shop counter and storefront. It connects to PharmaOS only through the API:
   - Rush Care sends consented, aggregated sell-through.
   - PharmaOS sends recall notices back.

   There is no shared database.
3. Commercial path: contract manufacturing first; an own plant is a separate later decision (see `07-FINANCIAL-MODEL.md`).
4. Safety and AI boundaries:
   - AI agents recommend and draft. People approve.
   - No software writes to production equipment.
   - Industrial integration is read-only.
5. Rush Care's build plan (`docs/PHASES.md`) is not displaced. The owner chose to start PharmaOS P1 now, in parallel.

## Where the code lives

Until PharmaOS gets its own repository, its services live in `pharmaos/` at the root of this repo (`pharmaos/core`, `pharmaos/ai`, later `pharmaos/web` and `pharmaos/mobile`). Each folder is a separate app with its own dependencies, tests and CI job. Nothing in `pharmaos/` is loaded by the Botble app, and nothing in Botble is loaded by PharmaOS. Moving a folder to its own repo later is a `git subtree split`.

## Consequences

- There are two databases (MySQL and PostgreSQL) and two Laravel apps to run. The team knows Laravel, which limits the cost of this.
- PostgreSQL RLS gives stronger tenant isolation for multi-organisation GMP data than the MySQL scope-plus-tests approach.
- Rush Care's rules (integer money, append-only ledgers, UUID v7, sync that never rejects) carry over as conventions.

## Alternatives rejected

| Alternative | Why rejected |
|---|---|
| Build PharmaOS inside the Botble app | A CMS is the wrong base for validated GMP records. It also couples release cycles and enlarges the validation scope. |
| Everything on MySQL | No RLS for cross-organisation isolation. Weaker support for constraints, partitioning and time-series. |
| Microservices per module from day one | Too much operational load for a 4-person team. Use a modular monolith in Core, with Python AI as the only separate service at first. |
