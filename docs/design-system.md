# Betanor design system (DS)

An original, enterprise-grade design system for the whole Betanor Hospitality
ERP. Benchmarked for clarity and simplicity against modern hospitality software;
**not** a copy of any vendor's interfaces, branding or assets.

Mobile-first, minimal, professional, accessible, fast. One set of tokens and
components, reused across every module — existing and future. No app-wide
redesign should be needed again; new modules consume these tokens/components.

- **Tokens + components:** `public/css/betanor.css` (`:root` tokens, then the
  `DS-02` section).
- **Behaviour:** `public/js/betanor.js` (tables, dialogs, sidebar rail).
- **Living reference:** `/_design-system` (dev only) — rendered showcase.
- **Coverage tracker:** `docs/ui-amendment-matrix.md`.
- **Responsive rules:** `docs/responsive-standard.md`.

> Bump the `?v=` asset query in the layouts whenever you edit the CSS/JS.

## 1. Design tokens (`:root`)

All in `betanor.css`. Use the variables — never hard-code a hex, size or radius.

| Group | Tokens |
|---|---|
| Brand (tenant-overridable) | `--brand-primary` #142B4D, `--brand-accent` #B58A32, `--brand-primary-soft/-strong`, `--tech-blue` |
| Neutral (constant) | `--ink` #17212E, `--ink-soft`, `--muted` #64748B, `--line` #E2E8F0, `--bg` #F6F8FB, `--surface` #FFF |
| Status (constant) | `--ok/warn/err/info-fg` (#16803C/#A16207/#B91C1C/#1D4ED8) + soft bg + line |
| Shape/depth | `--radius-sm/·/lg`, `--shadow-sm/·/lg` |
| Layout | `--sidebar-w` 256, `--sidebar-w-collapsed` 68, `--topbar-h` 60, `--maxw` 1200 |
| Spacing | `--space-1…8` (4→48) |
| Heights | `--h-control` 40, `-sm` 32, `-lg` 48, `--tap-min` 44 |
| Icons | `--ic-sm` 16, `--ic` 18, `--ic-md` 20, `--ic-lg` 24 |
| Type ramp | `--fs-marketing` 36–64, `--fs-title` 24–30, `--fs-section` 20, `--fs-card` 17, `--fs-body` 15, `--fs-support` 13 |
| Focus / motion | `--focus-ring`, `--dur-fast/·/slow` (120/180/240ms) |

**Tenant theming:** the branding module may override `--brand-*` only. The
neutral + status scales stay fixed so contrast/accessibility never regress.

## 2. Typography

Clean sans-serif (Instrument Sans for Latin — an Inter-equivalent lightweight
face — + Noto Sans Ethiopic for Amharic, both self-hosted; no remote CSS). Use
the type-ramp tokens. Financial values, dates and quantities use tabular
numerals (`.num`, `.mono`, `.amount`, or the listed element classes). Amharic
gets `--lh-amharic` line-height; test long translated labels for clipping.

## 3. Breakpoints

320 · 375 · 430 · 768 · 1024 · 1280 · 1440 · 1920+. Fluid grids, not fixed
widths. Reorganise per device — don't just shrink the desktop view.

## 4. Components (see `/_design-system`)

- **Buttons:** `.btn` (primary), `.btn-ghost` (secondary), `.btn-outline`,
  `.btn-text`, `.btn-danger` (destructive), `.btn-icon`, `[aria-busy=true]`
  (loading), `:disabled`. One primary action per focused section; ≥44px targets
  on phones; destructive is visually distinct + confirmed.
- **Status chips:** `.status-chip--ok/warn/err/info/muted` — always dot/icon +
  label, never colour alone.
- **Forms:** labels above fields (not placeholder-only); `.form-row`
  (multi-column desktop → single-column phone); shared inputs ≥46px / 16px font
  on phones; inline validation near the field.
- **Tables:** semantic `<table>` + header row. `betanor.js` wraps for scroll,
  adds `data-label`s, and converts simple tables to record cards on phones; add
  `.table--scroll` to keep a complex/wide grid scrolling instead.
- **Dialog / drawer / sheet:** `.modal` (+ `modal--drawer`, `modal--sheet`),
  opened with `data-modal-open` / closed with `data-modal-close`, scrim or Esc.
  Focus-trapped, body-scroll-locked; full-screen/bottom-sheet on phones.
- **Navigation:** fixed collapsible sidebar (256px ⇄ 68px rail with tooltips,
  persisted) that scrolls independently of content; drawer on mobile; account
  menu as a bottom sheet on phones.
- **Also:** `.breadcrumb`, `.tabs`, `.card`, `.stat`/`.tile` KPI cards,
  `.empty` / `.skeleton` states, `.alert`, `.toast`, branded error pages.

## 5. Accessibility (target WCAG 2.2 AA)

Sufficient contrast (checked), visible `--focus-ring`, keyboard-navigable menus
and dialogs, labelled controls, status by icon+label (not colour), reduced-motion
honoured, ≥44px touch targets. Validate with automated + manual checks.

## 6. How to build a new module screen

1. Use the shared layout (`@extends('layouts.app')`) — you inherit the shell,
   nav, tokens and responsive behaviour.
2. Compose from the components above. Don't invent one-off styles; add a token
   or component here if something is genuinely missing.
3. Use `.status-chip`, `.num` for money/dates, the modal system for popups.
4. Verify at 320/768/1280/1920 and with keyboard; check Amharic labels.
