# Betanor responsive standard (RSP)

Responsiveness is a **permanent development standard** for every Betanor
Hospitality ERP module — existing and future. Every page, component, table,
form, dialog and dashboard must work, mobile-first, across the supported
viewports **without exception**.

## Supported viewports

Design and test at: **320, 375, 430, 768, 1024, 1280, 1440, 1920px+**, in both
portrait and landscape. Target: no horizontal page overflow, no overlap, no
clipped buttons, no truncated data, touch targets ≥ 44px on phones.

The shared system lives in two files and applies to every module automatically
through the shared layouts (`resources/views/layouts/app.blade.php`,
`auth.blade.php`):

- `public/css/betanor.css` — the design system + the `Responsive hardening`
  section (search `RSP-01`).
- `public/js/betanor.js` — progressive enhancement (tables, dialogs).

> When you change `betanor.css` or `betanor.js`, bump the `?v=` query in the
> layouts so clients pick up the new asset.

## RSP-01 — Overflow guards (automatic)

`betanor.css` constrains media (`img/svg/video/canvas` → `max-width:100%`),
clips stray overflow on `.main`, collapses fluid grids to one column on small
screens, and truncates the topbar title. You get this for free; don't set fixed
pixel widths/heights that fight it.

## RSP-02 — Data tables (automatic + opt-out)

`betanor.js` enhances **every** `<table>` on load:

1. Wraps it in a `.table-wrap` so it scrolls **inside its card** instead of
   pushing the page sideways (controlled horizontal scroll).
2. Normalises a `<th>` first row into a real `<thead>`.
3. Copies each column header onto its body cells as `data-label`.
4. Tags **simple** tables (no `colspan`/`rowspan`, ≤ 6 columns) with
   `.table--cards`, which renders each row as a **record card** on phones
   (≤ 640px) — every value keeps its label, every row action stays reachable.

**Authoring rules**

- Write normal semantic tables with a header row. No extra markup needed to get
  responsive behaviour.
- For a **complex / wide** table (financials, comparison grids, calendars) that
  should keep horizontal scroll instead of becoming cards, add
  `class="table--scroll"` to the `<table>`.
- Keep row actions in the **last** cell so they land at the foot of the card.

## RSP-03 — Dialogs, drawers, bottom sheets

Use the shared modal system instead of ad-hoc popups:

```html
<button data-modal-open="edit-room">Edit</button>

<div class="modal" id="edit-room">            {{-- add modal--drawer or modal--sheet --}}
  <div class="modal__scrim"></div>
  <div class="modal__panel">
    <div class="modal__head"><h2>Edit room</h2>
      <button class="modal__close" data-modal-close aria-label="Close">×</button></div>
    <div class="modal__body"> … form … </div>
    <div class="modal__foot">
      <button class="btn-ghost" data-modal-close>Cancel</button>
      <button type="submit" form="…">Save</button>
    </div>
  </div>
</div>
```

- Desktop: centered dialog, or a right side-drawer with `modal--drawer`.
- Phones: full-screen, or a bottom sheet with `modal--sheet`.
- Close via the × button, the scrim, or `Esc`. Body scroll locks while open;
  focus is trapped and restored. The body always scrolls; the header/footer
  (with Save/Cancel) stay reachable.

## RSP-04 — Forms, navigation, dashboards

- Forms: use `.form-row` (multi-column on wide, single-column on phones) and the
  shared inputs (already ≥ 46px tall, 16px font on phones to avoid iOS zoom).
- Navigation: the console sidebar collapses to a drawer under 960px (hamburger
  in the topbar); the account menu (with Log out) is a bottom sheet on phones.
- Dashboards: use `.dash-tiles` / `.quick-grid` / `.grid--auto`; they reflow to
  one column on small screens automatically.

## Error pages

Branded, self-contained, responsive error pages live in
`resources/views/errors/` (404, 403, 401, 419, 429, 500, 503). They render even
when tenant resolution, the DB or the stylesheet are unavailable.

## QA checklist (per change)

- [ ] No horizontal page scroll at 320, 375, 768, 1280, 1920.
- [ ] Tables: scroll inside their card, or convert to record cards on phones,
      with all data + actions intact.
- [ ] Forms, dialogs, nav usable on a phone; Save/Cancel always reachable.
- [ ] Desktop layout unchanged.
- [ ] Amharic and long English text wrap; nothing clipped.
