# ADR-001: Build Rush Care on the IRON Laravel + Botble code base, not Next.js + Supabase

Date: 20 Nov 2026 · Status: accepted (owner's instruction) · Supersedes: the DawaDesk pack's stack table

## Problem

The DawaDesk pack specifies Next.js + Supabase (Postgres RLS) + Dexie + Vercel. The owner wants to build on an existing Laravel project (IRON Security: Laravel 13, Botble CMS, MySQL) that they already know and host.

## Evidence

- The IRON code base already has: admin auth with roles and permissions (Botble ACL), new-device email codes and idle sign-out (`LoginSecurityService`), an audit pattern, private-disk file serving with permission checks (IRON ADR-001), a Pesapal gateway plugin, dompdf, maatwebsite/excel, spatie/simple-excel, Sanctum, a scheduler, and a working deploy-over-SSH flow to shared hosting.
- The owner deploys PHP + MySQL today. Laravel + MySQL also runs on Ugandan hosts, which matters for the data-residency question (COMPLIANCE.md).
- What we lose: Postgres row-level security, and one TypeScript domain package shared by device and server.

## Decision

| Pack (Next.js) | Rush Care (Laravel) |
|---|---|
| pnpm monorepo, `packages/core` | One Botble plugin `platform/plugins/rush-care`; pure-PHP `src/Domain` with PHPUnit tests |
| Postgres + RLS | MySQL 8 + `BelongsToShop` global scope + `EnsureShopMember` middleware + policies + an isolation test suite that stands in for RLS |
| Supabase Auth | Botble ACL users (owner, pharmacist, admin roles); attendants use device-local PINs |
| Next.js PWA + Dexie | `/counter`: a separate lightweight Blade layout + vanilla ES modules + Dexie (pinned), service worker, no Botble admin assets |
| One TS domain package on both sides | PHP domain is the authority. The counter carries a small JS copy of the **blocking** rules only (expiry, recall, drug class, FEFO). Shared JSON test vectors keep the two in step |
| zod | Laravel FormRequest validation |
| Supabase cron | Laravel scheduler (`schedule:run` every minute from host cron) + database queue |
| Vitest | PHPUnit 12 (domain + feature), `node --test` for counter JS (no extra dependency) |
| Playwright | Playwright (unchanged) |
| Vercel + Supabase hosting | Any PHP 8.3+/MySQL 8 host. Ugandan host preferred (COMPLIANCE.md) |

## Security and cost impact

- Without RLS, a missed scope leaks one shop's data to another. Mitigations: the global scope is on by default and fails closed when no shop context is set. Every controller test runs with two shops. The isolation suite is part of every exit gate.
- Botble licence: a new paid product probably needs its own licence (Human task 16).
- Hosting stays cheap (shared hosting or a small VPS).

## Rollback

If the Botble licence or its admin weight becomes a problem, the `rush-care` plugin depends on Botble only for admin auth/ACL, the admin shell and tables. `src/Domain`, the models, the sync API and the counter are plain Laravel. They can move into a plain Laravel 13 app with Breeze/Fortify auth. Keep it that way: never call Botble helpers from `src/Domain`, `src/Services` or the counter.
