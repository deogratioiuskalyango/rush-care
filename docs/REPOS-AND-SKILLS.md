# How the 23 repos are used in Rush Care

Checked 20 Nov 2026 by reading each repo's README, skills and licence. "Use" means install the skill or run the tool; it does not mean copying code into Rush Care.

## Used in the build (Phases 0–5)

| Repo | What it is | Where it's used |
|---|---|---|
| DietrichGebert/ponytail (MIT) | Coding discipline skill: smallest complete change; `ponytail-review`, `ponytail-audit`, `ponytail-debt` | Every phase; `ponytail-audit` in Phase 4 security pass |
| pbakaus/impeccable (Apache-2.0) | Design skill with `shape`, `audit`, `critique`, `harden`, `polish`, `document`; Operate mode for app UI | Phase 0 (`init`, `document`), every new screen (`shape`/`audit`), Phase 5 (`critique`, `polish`) |
| nextlevelbuilder/ui-ux-pro-max-skill (MIT) | Design-system generator. This repo has no Tailwind/shadcn: use its output as CSS custom properties (see `docs/DESIGN.md`) | Phase 0 design tokens check |
| emilkowalski/skills (MIT) | `mobile-native`, `break-ui`, `animate`, `review-animations`, `pick-ui-library` | Phase 2 counter screen, Phase 5 hardening |
| blader/humanizer (MIT) | Rewrites AI-sounding text | Phase 5 UI copy and docs; all marketing copy |

## Used after the pilot (Phases 7–8)

| Repo | Where |
|---|---|
| Nutlope/hallmark (MIT) or Leonxlnx/taste-skill (MIT) | Marketing site (pick one) |
| every-app/open-seo (MIT) | `local-seo`, `seo-audit`, `keyword-research`; needs DataForSEO key and the OpenSEO MCP |
| calcom/cal.diy (MIT) | Self-hosted demo booking (or just use hosted Cal.com) |
| chatwoot/chatwoot (MIT core; `enterprise/` separate) | Self-hosted support inbox with a WhatsApp channel once support volume grows |
| charlie947/motion-graphics-skills (MIT) | `brand-intake`, `launch-video`, `animated-chart`, `reel-export` for launch content |
| Barty-Bart/motion-graphics (MIT) | `explainer-default` product demo video |
| mvanhorn/last30days-skill (MIT) | Research what owners and pharmacists are saying online before launches |
| D4Vinci/Scrapling (BSD-3) | Collect public NDA notices (recalls, registers) into the admin tool, if the site's terms allow. No personal data |
| onyx-dot-app/onyx (MIT core; `ee/` separate) or Tencent/WeKnora (MIT) | Phase 8: self-hosted Q&A over SOPs and guidelines for attendants. Pick one; Onyx if you want connectors, WeKnora if you want a lighter RAG + wiki |

## Not used in Rush Care, and why

| Repo | Reason |
|---|---|
| opf/openproject (GPL-3.0) | Full project-management suite; GitHub Issues + PHASES.md is enough for a solo build. Use only if a team joins |
| CloudAI-X/threejs-skills (MIT) | No 3D in a pharmacy app. Fine for a marketing hero if ever wanted |
| wheresryan22/anatomy (MIT) | Interactive explainer figures; not needed for the product |
| wide-trace/open-higgsfield (no licence file) | Image/video generation studio; can't reuse its code. Use for marketing images only via its hosted app |
| debpalash/VoiceStudio (AGPL-3.0) | Local voice cloning/dubbing. Interesting later for spoken medicine instructions in local languages, but AGPL: don't embed in the SaaS; run it separately to produce audio files, and check its language quality with native speakers |
| morluto/rea, storytold/craft-anything | Reverse-engineering and clone-building tools. Don't point them at competitors' apps (e.g. Maisha Meds): legal and ethical risk, and Rush Care should win on owner control, not copying |

## Install for this project

Installed on 16 Dec 2026 **in the repo**, so every session (cloud or local, Claude Code or Codex) has them without reinstalling:
- The files are in `.agents/skills/`. `.claude/skills/` holds symlinks to them.
- `skills-lock.json` records each source and version.

Installed:
- ponytail: `ponytail`, `-review`, `-audit`, `-debt`, `-help`, `-gain`, `-task-to-pr`
- impeccable
- ui-ux-pro-max
- humanizer
- Emil Kowalski's web skills: `mobile-native`, `break-ui`, `animate`, `review-animations`, `pick-ui-library`, `emil-design-eng`, plus his other web-motion skills

Left out as unused: Swift, Expo, Sonner, and the slide, banner, brand, logo and shadcn generators that come in the same packages.

```bash
# restore after a fresh clone, if links are missing
npx skills install
# add or update (project scope, both agents)
npx skills add <owner/repo> -p -a claude-code codex -s <skill-name> -y
npx skills update -p
# impeccable: install from GitHub; `npx impeccable install` downloads from impeccable.style, which cloud sessions block
npx skills add pbakaus/impeccable -p -a claude-code codex -y
```

This project's own skills live in the same folders: `deo-build-workflow`, `uganda-pharmacy-domain` and `rush-care-laravel`. They are real folders in both `.claude/skills/` and `.agents/skills/`, not links. Edit the `.claude/skills/` copy first, then copy those three folders to `.agents/skills/`. Don't use `rsync --delete` any more: it would wipe the installed skills.

```bash
for s in deo-build-workflow uganda-pharmacy-domain rush-care-laravel; do rsync -a --delete .claude/skills/$s/ .agents/skills/$s/; done
```

The new `skills-lock.json` belongs to Rush Care. The IRON `composio` skill is already gone.
