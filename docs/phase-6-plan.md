# Phase 6 — Public guest portal (WEB)

A public, unauthenticated surface for booking a stay and viewing a digital menu,
on top of Phases 1–5. The tenant is resolved from the host (`ResolveTenant`);
there is no login. Each feature is gated on its subscription entitlement.

## Scope delivered

- **Schema** (`2026_12_29_000013_add_public_tokens`): a reservation gains an
  unguessable `public_token`; an outlet gains a `menu_token` for QR access.
- **Services** (`app/Domain/Web/Services`):
  - `PublicBookingService` — delegates to the **same `ReservationService`** as the
    front desk, so public (channel) bookings draw on identical locked inventory
    and cannot overbook (WEB-02). Issues the guest's secret token.
  - `GuestPortalService` — resolves a reservation only with the correct
    confirmation number **and** its token (constant-time compare); any wrong or
    blank token, or another booking's token, returns nothing → 404 (WEB-06).
  - `PublicMenuService` — resolves one outlet from a valid QR token and lists only
    available items; an unknown/blank token resolves nothing (WEB-03).
- **Controller + routes** (public, no auth): `/stay` (property + booking form),
  `POST /stay/book`, `/booking/{confirmation}?token=…`, `/m/{token}` (digital
  menu). Booking requires the `pms` entitlement; the menu requires `pos`;
  otherwise 404.
- **Views**: branded property/booking/confirmation and digital-menu pages (Blade,
  inline CSS), reusing the shared layout.
- **Seed**: a stable QR menu token per outlet that has a menu.

## Tests (on MariaDB — 58 pass total)

- `PublicPortalTest`:
  - **WEB-02**: a public booking of the only room makes the front desk find none
    for the same dates — shared inventory, no overbooking.
  - **WEB-06**: the correct confirmation+token resolves; wrong token, blank token
    and another booking's token are all denied.
  - **WEB-03**: a valid menu token resolves its outlet and shows only available
    items; invalid/blank tokens resolve nothing.

## Deferred / honest gaps

- Full CMS (reusable templates, image uploads, rich-text sanitising, scheduled
  publishing, content versioning/rollback — WEB-01/04) is modelled only as static
  property pages here; the authoring/versioning engine is a later slice.
- Public online payment/deposit at booking (WEB-02 payment option) reuses the
  Chapa simulator path and is not wired into the public flow yet.
- Email/SMS confirmations and campaigns (WEB-05) need provider adapters and are
  out of scope for this slice.
- Guest order-from-table flow (WEB-03 optional ordering) shows the menu only;
  placing an order from the QR page is a later addition.
