# Kickoff prompt for Claude Code (Rush Care, Laravel)

## Before you start

1. 🧑 Human task 17: create the GitHub repo and push (see `docs/HUMAN-TASKS.md`).
2. 🧑 Human task 18: install the third-party skills (`docs/REPOS-AND-SKILLS.md`). The project's own skills are already in `.claude/skills/` and `.agents/skills/`.
3. Tools: PHP 8.3+ (curl, gd, zip, pdo_mysql), Composer, MySQL 8 (or Docker/Sail), Node 22+, GitHub CLI. Create the database `rush_care_dev`.
4. `bash deploy/dev-setup.sh`
5. Open Claude Code in `rush-care-pharmacy/`, choose the strongest model, and paste the prompt below.

A full build of Phases 0–5 is long. If the session stops, open a new one and say: **"Continue the build from docs/PHASES.md."** The ticks, working notes and gate log carry the state.

## The prompt

```
You are building Rush Care, described in AGENTS.md and docs/. Build it end to end, Phases 0 to 5 in docs/PHASES.md, using the deo-build-workflow skill.

Rules for this run:
- Read AGENTS.md, docs/PRD.md, docs/ARCHITECTURE.md, docs/PHASES.md, docs/DESIGN.md, docs/COMPLIANCE.md and (Phase 0) docs/MIGRATION-FROM-IRON.md before writing code.
- Load and follow: deo-build-workflow, uganda-pharmacy-domain, rush-care-laravel, ponytail, impeccable.
- Work phase by phase on a branch per phase (phase-0, phase-1, ...). Before each phase, write its plan under "Working notes". After each task: test, tick it, commit. After each phase: run the exit gate, paste results into "Gate log", review the phase diff, tag phase-N-done.
- Check current official docs for Laravel 13, Sanctum, Dexie and Playwright before scaffolding; pin versions of anything new.
- Use the log messaging provider and manual payment provider throughout. Never send real messages or payments.
- Never touch IRON Security's server, repo or live data.
- Human tasks (docs/HUMAN-TASKS.md): build around them with stubs and feature flags, add any new ones you find, and keep going.
- Never invent drug classes, doses or regulations. Seed data and clinical text stay marked NEEDS PHARMACIST REVIEW.
- If a gate fails twice on the same item, record it under "Blocked" and move to the next independent task.
- Stop after Phase 5's exit gate, or if you need a decision from me that can't be undone (paid services, production data, publishing, buying the Botble licence).

When you stop, report: phases done with gate results, what's blocked, the human tasks I must do next, and any risk, in under 20 lines.
```

## After the build

- Do the human tasks in `docs/HUMAN-TASKS.md` (interviews first; they can start today).
- Then ask Claude Code: "Prepare Phase 6 pilot: production deploy checklist, onboarding packs for 3 shops (Rush Care Pharmacy first)."
