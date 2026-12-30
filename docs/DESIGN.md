# Rush Care — Design

Mode: **Operate** (Impeccable). The app is a tool used under pressure: a queue at the counter, bright sun through the shop door, a cracked 5" screen, one hand holding a box of tablets. Speed and clarity beat looks. This file is the source of truth for tokens and screens. `impeccable document` may refine it in Phase 0; keep it in sync with `resources/css/tokens.css`.

Contrast ratios below were computed (WCAG 2.x) on 20 Nov 2026.

## Principles

1. **One primary action per screen.** It sits at the bottom, within thumb reach, full width.
2. **Numbers first.** Totals, stock and change due are the biggest things on screen, in tabular numerals.
3. **Say why, in shop words.** Every block or warning names the reason and the next step: "Expired — remove from shelf".
4. **Never colour alone.** Status = colour + icon + word.
5. **Nothing waits on the network.** The counter never shows a spinner for a sale. Sync is a quiet pill.
6. **Worst case is the test case.** Long names ("Amoxicillin + Clavulanic Acid 625 mg Film-coated Tablets"), 0 stock, UGX 9,999,999 totals, 360 px width.

## Tokens

```css
:root {
  /* colour */
  /* Logo blue, chosen by the owner on 15 Dec 2026 (was pharmacy green). Green is now only the OK status. */
  --rc-ink:          #0E1A33;  /* body text       17.3:1 on paper, 16.0:1 on surface */
  --rc-ink-muted:    #4A5675;  /* secondary text   7.3:1 on paper,  6.7:1 on surface */
  --rc-paper:        #FFFFFF;
  --rc-surface:      #F3F6FB;  /* page background behind panels */
  --rc-line:         #D3DBE8;  /* dividers (non-text) */
  --rc-line-strong:  #7A88A3;  /* input and secondary-button borders; 3.6:1 on white */
  --rc-brand:        #1B4FD8;  /* primary buttons, current nav item; white text 6.7:1 */
  --rc-brand-strong: #1D3687;  /* logo navy: hover/pressed, owner hero; white text 10.9:1 */
  --rc-brand-tint:   #EAF0FD;  /* selected chip/row; brand text on it 5.8:1 */
  --rc-focus:        #1D3687;  /* 3 px focus ring + 2 px offset (white ring on navy) */
  --rc-rail:         #0F1E45;  /* sidebar ≥ 960 px; rail text #C9D4EE 10.9:1, white 16.3:1 */

  --rc-danger:       #B42318;  /* expired, recalled, blocked, void; 6.6:1 on white */
  --rc-danger-bg:    #FDECEA;  /* danger text on it 5.8:1 */
  --rc-warn-ink:     #7A4B00;  /* expiring soon, low stock */
  --rc-warn-bg:      #FFF3D6;  /* warn ink on it 6.7:1 */
  --rc-ok-ink:       #146C2E;  /* synced, paid, in stock */
  --rc-ok-bg:        #E8F5EC;  /* ok ink on it 5.8:1 */
  --rc-info-ink:     #5B3196;  /* prescription needed, antibiotic; moved off blue so it never reads as a button */
  --rc-info-bg:      #F2ECFB;  /* info ink on it 7.8:1 */

  /* type: system fonts, nothing to download on a 2 GB phone */
  --rc-font: system-ui, -apple-system, "Segoe UI", Roboto, "Noto Sans", sans-serif;
  --rc-num: font-variant-numeric: tabular-nums;           /* apply via .rc-num */
  --rc-text-xs: 13px; --rc-text-sm: 15px; --rc-text-md: 17px;   /* md = body on counter */
  --rc-text-lg: 20px; --rc-text-xl: 28px; --rc-text-2xl: 40px;  /* 2xl = sale total, change due */
  --rc-leading: 1.4;

  /* space (4 px grid) and shape */
  --rc-space-1: 4px; --rc-space-2: 8px; --rc-space-3: 12px; --rc-space-4: 16px;
  --rc-space-5: 24px; --rc-space-6: 32px;
  --rc-radius: 12px; --rc-radius-sm: 8px;
  --rc-tap: 48px;           /* minimum target on the counter; 44px elsewhere */
  --rc-shadow-bar: 0 -1px 0 var(--rc-line);  /* bottom action bar; no floating cards */

  /* motion */
  --rc-ease-out: cubic-bezier(.2, .8, .2, 1);
  --rc-dur: 180ms;          /* sheets and toasts only; nothing on keypress or list updates */
}
@media (prefers-reduced-motion: reduce) { :root { --rc-dur: 0ms; } }
```

Don't use: `--rc-ink-muted` lighter than shown (#6B7A73 is the floor at 4.5:1, #8A9893 fails), purple/blue gradients, cards inside cards, grey text on coloured backgrounds, an icon tile above every heading. One brand colour; the status colours do the rest. Chart bars: today `--rc-brand`, other days `#6A8DE5` (3.2:1 on white).

Dark mode: not in MVP. The counter is used in daylight; high contrast on white works better there. Add it only if pilots ask.

## Type and numbers

- Money: `UGX 12,500` (space after UGX, comma thousands, no decimals). The sale total and change due use `--rc-text-2xl` bold. Line totals use `--rc-text-md`, right-aligned, tabular.
- Quantities show the pack the attendant chose and the base units: `2 strips (20 tabs)`.
- Dates: `12 Mar 2027`; expiry relative where it matters: `Expires in 23 days`.
- Times: 24 h, Kampala: `14:32`.

## Components

| Component | Spec |
|---|---|
| **Primary button** | Full width on mobile, 56 px tall on the counter, `--rc-brand`, white 17 px semibold. Disabled = `--rc-line` background + muted text + the reason under it |
| **Secondary button** | White, 1 px `--rc-line` border, ink text, same height |
| **Danger button** | `--rc-danger` background; only for void / remove; always opens a confirm sheet |
| **Search field** | 56 px, sticky at the top of the sell screen, autofocus, clear button, searches name + generic + local name, typo-tolerant |
| **Product row** | Name (2 lines max, then ellipsis), strength · form, price per chosen pack, stock count; status badge on the right. Whole row is the tap target (≥ 64 px) |
| **Status badge** | Pill, 13 px semibold, icon + word: `Expired` (danger), `Recalled` (danger), `Class B — pharmacy only` (danger), `Needs prescription` (info), `Antibiotic` (info), `Low stock: 3` (warn), `Expires in 23 days` (warn), `Unclassified` (danger in drug shops) |
| **Blocked row** | Product row at full contrast (not greyed out, so it stays readable), danger badge, one line of reason + next step. Tapping opens the reason sheet; it never adds to the cart |
| **Cart line** | Name, qty stepper (− / value / +, each 48 px), pack picker (unit / strip / pack), line total right-aligned; swipe or tap ✕ to remove |
| **Total bar** | Fixed bottom bar: item count, total `--rc-text-2xl`, primary action ("Take payment"). Sits above the keyboard |
| **Payment sheet** | Bottom sheet: method chips (Cash · MTN MoMo · Airtel Money · Credit · Mixed); cash shows tendered keypad + quick amounts (exact, next 1,000, next 5,000, next 10,000) and change due in `--rc-text-2xl`; MoMo/Airtel shows a reference field; credit shows customer search/add |
| **PIN pad** | 3×4 grid of 72 px keys, dots for entered digits, staff avatars (initials) to pick first; lockout message with a countdown |
| **Sync pill** | Top-right on the counter: `● Synced 14:32` (ok) · `● 3 unsent` (warn) · `● Offline — sales are saved` (warn) · `● Phone removed from shop` (danger). Tapping shows detail. Never modal |
| **Toast** | Bottom, above the total bar, 3 s, text only: "Sale saved". No toast for routine actions in a loop |
| **Confirm sheet** | For irreversible actions only (void, remove device, erase customer). Title says the action and the object: "Void sale UGX 12,500?". Reason field when the rule needs one |
| **Empty state** | One sentence + one action: "No stock yet. Add your first delivery." [Add stock] |
| **Table (owner/admin, ≥ 768 px)** | Botble table, restyled with tokens; collapses to stacked cards at < 768 px with the key number on the right |
| **App shell** | ≥ 960 px: fixed 248 px navy rail (white wordmark `/brand/logo-light.png`, shop name + role, nav, user + Sign out). < 960 px: top bar (logo mark, page title as the `h1`, shop name) and a bottom tab bar of at most 4 items + More (dialog with the rest and Sign out). Same nav list feeds both |
| **Cart (phone)** | Docked above the tabs: "This sale · n items" toggle, total + Hold on one row, full-width Take payment under it. ≥ 960 px it becomes a 400 px right column |
| **Held sales** | Hold parks the cart on the phone (IndexedDB `meta.held`); "Held n" button by the search opens a list with Resume / discard. Resuming re-checks stock |
| **Barcode** | Optional per shop product, set on Stock in. In the search box a scanner's Enter adds the exact match; an unknown 8+ digit code says so |
| **Owner hero** | `--rc-brand-strong` panel: today's takings in `--rc-text-2xl`, sale count, yesterday, voids; Open the counter / See sales |
| **KPI tile** | White, 1 px line border, 13 px label over a 20 px number. Four in a row ≥ 720 px, 2×2 below |
| **Week bars** | HTML bars (text stays full size on phones), one hue, values on today and the best day only, `title` per bar, hidden table for screen readers |
| **Receipt** | 58 mm print CSS (`@page { size: 58mm auto }`), shop name, NDA licence no., date/time, lines, total, payment, attendant first name, "Thank you". WhatsApp text version with the same content |

Icons: one outline set at 20/24 px (Tabler, which Botble core already ships in `platform/core/icon`; on the counter, inline only the SVGs it uses). No emoji in the UI.

## Screens

### Counter (attendant, 360–390 px, offline)

```
┌───────────────────────────────┐   ┌───────────────────────────────┐
│ Rush Care · Akiki    ● 3 unsent│   │ ← Payment                     │
│ ┌───────────────────────────┐ │   │                               │
│ │ 🔍 Search medicine         │ │   │  Total         UGX 14,500     │
│ └───────────────────────────┘ │   │                               │
│ Paracetamol 500 mg tablets    │   │ [Cash] [MTN MoMo] [Airtel]    │
│ strip of 10 · UGX 1,000  84 ▸ │   │ [Credit] [Mixed]              │
│ ─────────────────────────────  │   │                               │
│ Amoxicillin 500 mg capsules   │   │ Given        UGX 20,000       │
│ Antibiotic · strip UGX 3,500 ▸│   │ [Exact][15,000][20,000][50,000]│
│ ─────────────────────────────  │   │                               │
│ Coartem 20/120 tablets        │   │ Change due                    │
│ ⛔ Recalled — keep aside       │   │     UGX 5,500                 │
│ ─────────────────────────────  │   │                               │
│ ⋯                             │   │                               │
├───────────────────────────────┤   ├───────────────────────────────┤
│ 3 items        UGX 14,500     │   │ [      Complete sale      ]   │
│ [      Take payment       ]   │   └───────────────────────────────┘
└───────────────────────────────┘
```

The symbols in these sketches (🔍 ⛔ ⚠ ▸ ●) stand for icons from the icon set; they are not emoji in the UI.

Flow: PIN switch → Sell (search → tap row → cart) → Take payment → Complete sale → Receipt (Share on WhatsApp · Print · New sale). Target: repeat item in under 20 s, ≤ 6 taps.

Other counter screens: PIN switch, Receipt, Today (my sales, unsent count), Cash count (expected vs counted, reason if variance), Void a sale (reason required), Customers (credit), Stock look-up (read-only for attendants, no costs).

### Owner (Botble admin shell, mobile-first)

```
┌───────────────────────────────┐
│ Rush Care Pharmacy ▾   Today ▾│
│ Sales            UGX 1,284,500│
│ Cash expected      UGX 812,000│
│ Cash counted       UGX 805,000│
│ ⚠ Short by UGX 7,000 (Akiki)  │
│ MoMo / Airtel      UGX 472,500│
│ ─────────────────────────────  │
│ ⚠ 2 voids · 1 discount  ▸     │
│ ⚠ 6 items low on stock  ▸     │
│ ⚠ 4 batches expire ≤ 30 days ▸│
│ Credit owed        UGX 145,000▸│
│ Antibiotics sold: 18          ▸│
│ Last sync 18:02               │
└───────────────────────────────┘
```

Screens: Today (above) · Last 7 days · Staff (per-attendant sales, voids, discounts) · Stock (list, stock in, import, adjust) · Expiry (30/60/90, value at cost) · Credit book · Audit log · Devices and staff (pair, revoke, PINs) · Exports · Settings (shop, closing time, warn days) · Billing.

### Pharmacist (pharmacies only)

Prescriptions list and capture · Controlled drugs register (running balance, print) · Product review queue (NEEDS PHARMACIST REVIEW items) · Antimicrobial sales report.

### Rush Care admin (≥ 768 px is fine)

Master list (filter: needs review, class, antimicrobial) · Recalls (enter, see affected shops/batches) · Shops (sync health, last summary, subscription) · Billing.

## Copy

Speak to an attendant, not a developer. Short sentences, numbers instead of adjectives.

| Situation | Text |
|---|---|
| Expired batch | Expired — do not sell. Move to the expired box and record it. |
| Recalled batch | This batch is recalled by NDA. Do not sell. Keep it aside for return. |
| Class A/B in a drug shop | Not allowed in a drug shop (Class B). Refer the customer to a pharmacy. |
| Prescription needed | Needs a prescription. Record the prescriber before you sell. |
| Low stock | Stock low — 3 boxes left |
| Offline | Offline — sales are saved on this phone. |
| PIN lockout | Too many wrong PINs. Try again in 4:59. |
| Device revoked | This phone was removed from the shop. Ask the owner. |

Clinical text (the antibiotic prompt and the four messages above) comes from `docs/clinical-content.md` and stays marked NEEDS PHARMACIST REVIEW until signed off.

## Accessibility floor

Keyboard reachable on owner/admin screens · visible 3 px focus ring · 4.5:1 text contrast (all tokens above pass) · every input has a visible label (placeholders are not labels) · status never by colour alone · respects reduced motion · works at 200 % text zoom without horizontal scroll · `lang="en"` and translatable strings.

## Checks for every UI task

1. `impeccable shape` before building; `impeccable audit` after.
2. Look at it at 390 px and 1440 px (browser pane) with worst-case data.
3. Counter screens: Chrome device emulation with 4× CPU slowdown; no layout shift when the keyboard opens.
4. Copy pass with `humanizer` before Phase 5.

## Storefront (Persuade mode) — `platform/themes/rushcare`

The customer shop is a marketing surface, so it may use motion and a warm accent, but it keeps the same brand green and status colours. Source: `platform/themes/rushcare/public/css/rushcare.css`.

- **Type:** Plus Jakarta Sans (display, 600–800) + Inter (body). Loaded from Google Fonts with `display=swap`; system fonts are the fallback.
- **Extra tokens:** `--rc-accent #F2A93B` (search button, deals, cart badge; decorative, never body text on white), `--rc-brand-tint #E3F2EC`, `--rc-radius 14px`, `--rc-radius-lg 24px`, `--rc-shadow-2`, `--rc-ease-spring`.
- **Motion:** hero cross-fade with progress dots (6 s, pauses on hover/focus/hidden tab, swipe on touch); scroll reveal with stagger; delivery steps fill in sequence; cart badge bump; floating hero art; brand marquee; WhatsApp button ripple. All off under `prefers-reduced-motion`.
- **Layout:** sticky green header (logo · deliver-to · search · upload prescription · account · cart), dark green category rail, phone tab bar under 992 px (Home · Categories · Rx · Cart · Account). Product rails scroll-snap 5/4/3/2 cards.
- **Product card:** square image (pill icon when there is no image), deal % badge (danger), "Prescription needed" badge (info), brand, two-line name, price + struck price, full-width add button.
- **Honesty rules:** no delivery time, fee, licence number or phone number is hard-coded; they come from Theme options and shipping rules and are hidden when empty.
