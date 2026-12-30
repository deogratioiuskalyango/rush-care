---
name: deo-build-workflow
description: Phase-by-phase build workflow for Deogratious's products. Use when starting or continuing a build that has a docs/PHASES.md (or when asked to "build the next phase", "continue the build", "run the plan", "ship phase N"), and when planning a new product end to end. Not for one-line fixes or questions.
---

# Build workflow

A build runs as phases from `docs/PHASES.md`. Each phase has tasks (checkboxes) and an exit gate. You finish a phase only when its gate passes.

## 1. Orient (every session start)

1. Read `AGENTS.md` (or `CLAUDE.md`), `docs/PRD.md`, `docs/ARCHITECTURE.md` and `docs/PHASES.md`.
2. Find the first phase with unticked tasks. That's the current phase.
3. Run the existing checks (`pnpm install`, `pnpm typecheck`, `pnpm test`, `pnpm build`, or what the repo uses). If something is already broken, fix that first and note it in `docs/PHASES.md` under "Notes".

## 2. Plan the phase

Write 5–15 lines at the top of the phase (in PHASES.md, under "Working notes"): files to create or change, the order, and how each task will be checked. Keep scope to what the phase lists. New ideas go under "Later", not into this phase.

## 3. Build

- Follow Ponytail: smallest complete change, reuse before adding, no speculative code. If the `ponytail` skill is installed, apply it.
- Work task by task. After each task: run the relevant tests, tick the checkbox, commit with a plain message (`phase-2: add stock-in form with batch and expiry`).
- Domain logic (money, stock, expiry, drug class rules, sync) gets unit tests before or with the code.
- UI tasks: if `impeccable` is installed, run `shape` before a new screen and `audit` after. Check the screen at 390 px wide with worst-case data (long product names, zero stock, 7-digit UGX totals).
- Don't touch earlier phases' code unless a task needs it; if you must, re-run their tests.

## 4. Exit gate (before moving on)

All of these, in order:
1. `typecheck`, `lint`, `test` and `build` pass. Paste the summary lines into the phase's "Gate log".
2. The phase's acceptance checks pass. Each check states how it was verified (test name, script output, screenshot path).
3. Security pass on the diff for this phase: auth on every route, row-level security on every new table, no secrets in code, input validated at the server. Use `ponytail-review` if installed.
4. `docs/PHASES.md` updated: tasks ticked, gate log filled, anything deferred listed under "Later" with a reason.
5. Tag the commit `phase-N-done`.

If a gate fails twice on the same item, stop and write what's blocking under "Blocked" with what you tried.

## 5. Human gates

Some steps need the owner, not code: business verification for WhatsApp, payment aggregator onboarding, PDPO registration, pharmacist review of clinical content, pilot shop visits. When a phase reaches one:
- Build everything around it with a stub or sandbox (feature flag off).
- Write the exact steps the owner must take in `docs/HUMAN-TASKS.md`.
- Continue with the next task that doesn't depend on it.

## 6. Reporting

At the end of a session, reply with:
- Phase and tasks finished, with the gate log result.
- What's next.
- What you skipped or didn't verify, and any risk (two lines max).

## Rules that never bend

- Never invent medical facts, doses, drug classes or regulations. Use what's in the repo's domain docs or mark `NEEDS PHARMACIST REVIEW`.
- Never run destructive commands against production data, never commit secrets, never send real messages or payments outside sandbox mode without the owner saying so in this session.
- Never mark a task done that you haven't verified.
