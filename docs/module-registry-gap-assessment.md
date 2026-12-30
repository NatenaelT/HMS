# ERP Module Registry — functionality gap assessment

_Prepared 2026-12-30. Baseline: 50-module central registry (`erp_modules`,
brief §8), seeded by `ErpModuleSeeder`. Verified against the actual codebase
(`app/Domain/*`, tenant controllers, routes) rather than the registry's
self-declared status flags, which were partly aspirational._

## 1. Method

Each registry module was cross-checked against three facts:

1. **Entitlement** — does it link to a `feature_catalog` flag a package can grant?
2. **Backend** — is there real domain code (`app/Domain/<Module>`), a tenant
   controller and routes?
3. **Surface** — can an entitled tenant actually use it in the console?

A module is only **genuinely production-ready** when all three hold _and_ it has
feature tests. The registry's own `implementation_status` was found to overstate
several modules (marked `in_progress` with no dedicated code), so this report is
the corrected source of truth.

## 2. Verified reality (at baseline, before this effort)

### Genuinely implemented and in use (21)

Property Management, Front Office, Housekeeping, Night Audit, Restaurant POS,
Kitchen Display, Recipe & Food Costing, Banquet & Catering, Financial
Accounting, Accounts Payable, Procurement, Supplier Management, Inventory &
Warehouse, Guest CRM, Loyalty & Membership, Events & Conferences, Guest Feedback,
Human Resource Management, Payroll, Website Builder & CMS, SaaS Administration.

These have domain services, controllers, Blade consoles and feature tests, and
are correctly gated by subscription entitlements.

### Marked `in_progress` but **no dedicated code** (9) — status was aspirational

Bar Management, Table Reservation, Room Service, Accounts Receivable, Cash &
Treasury, Workforce Management, Guest Experience Portal, Multi-Property
Management, Integration & Device Management. (Some reuse an existing feature flag
for navigation but ship no distinct functionality.)

### `not_started` — no code (20)

Central Reservation System, Revenue Management, Channel Management, Laundry,
Minibar, Concierge, Food Delivery, Food Safety, Budget & Cost Control, Fixed
Assets, Tax & Fiscal, VIP Guest, Spa & Wellness, Gym & Recreation,
Transportation & Fleet, Engineering & Maintenance*, Security & Incident, Quality
& Compliance, Sustainability, Business Intelligence & Analytics.

\* Engineering & Maintenance is delivered by this effort — see §4.

## 3. The registry **management** itself is complete

The platform-side registry admin (`PlatformModuleController`) already supports
list/filter/search, create, edit and update with audit logging and permission
gating; the tenant **module control center** (`TenantModuleCenter`) correctly
classifies each module as active / included-pending / add-on / upgrade-required /
roadmap from the live subscription. No gap there. The gap is **operational module
functionality**, which this programme builds out slice by slice.

## 4. Delivered in this effort

Each slice ships an additive migration, tenant-owned models with composite FKs +
a negative cross-tenant test, a domain service, controller, Blade console, nav,
permissions, an entitlement flag, and feature tests — green on MariaDB and
Pint-clean. Registry status flips to `production_ready` only when the slice lands.

| Slice | Module | Entitlement | Plans |
|-------|--------|-------------|-------|
| 1 | Engineering & Maintenance | `maintenance` | Hotel Pro, Enterprise |
| 2 | Laundry & Valet | `laundry` | Hotel Essential, Hotel Pro, Enterprise |
| 3 | Minibar | `minibar` | Hotel Pro, Enterprise |
| 4 | Concierge & Guest Requests | `concierge` | Hotel Pro, Enterprise |
| 5 | Security & Incident | `security_incident` | Hotel Pro, Enterprise |
| 6 | Food Safety (HACCP) | `food_safety` | Restaurant Pro, Hotel Pro, Enterprise |
| 7 | Quality & Compliance | `quality_compliance` | Hotel Pro, Enterprise |
| 8 | Sustainability | `sustainability` | Hotel Pro, Enterprise |
| 9 | Accounts Receivable | `accounts_receivable` | Hotel Pro, Enterprise |
| 10 | Cash & Treasury | `cash_treasury` | Hotel Pro, Enterprise |
| 11 | Budget & Cost Control | `budget_cost_control` | Hotel Pro, Enterprise |
| 12 | Fixed Asset Management | `fixed_assets` | Hotel Pro, Enterprise |
| 13 | Tax & Fiscal Management | `tax_fiscal` | Hotel Pro, Enterprise |
| 14 | Table Reservation | `table_reservation` | Restaurant Pro, Hotel Pro, Enterprise |
| 15 | Room Service | `room_service` | Hotel Pro, Enterprise |
| 16 | Bar Management | `bar_management` | Restaurant Pro, Hotel Pro, Enterprise |
| 17 | Spa & Wellness | `spa_wellness` | Hotel Pro, Enterprise |
| 18 | Gym & Recreation | `gym_recreation` | Hotel Pro, Enterprise |
| 19 | VIP Guest Management | `vip_guest` | Hotel Pro, Enterprise |
| 20 | Transportation & Fleet | `transportation_fleet` | Hotel Pro, Enterprise |

**Increment 1** (slices 1–8) is merged (PR #26) and **live in production**.
**Increment 2** (slices 9–13, the Finance set) is in PR #27, full suite green.
Slices 9–13 are GL-aware: AR, Budget (live GL variance), and Tax (GL tax-payable
reconciliation) read from the double-entry ledger, so the figures reconcile to
the books.

**Increment 3** (slices 14–16, restaurant operations) is built and green
locally (300 tests / 927 assertions on MariaDB, Pint clean), held from push
until increment 2 merges so the deploy pin stays unambiguous. Table Reservation
adds an overlap + capacity guard against existing dining tables; Room Service
and Bar reuse the orders+items pattern with server-computed totals and menu
price snapshots.

### Slice 1 — Engineering & Maintenance (`engineering_maintenance`)

Benchmarked against the maintenance/job-ticket modules in Oracle OPERA, Mews and
Cloudbeds. Ships:

- **Asset register** — equipment/rooms/vehicles/systems with category, location,
  status and an optional preventive-service interval.
- **Work-order workflow** — sequential per-tenant references, priority,
  category, optional asset + employee assignment, and a controlled lifecycle
  (`open → assigned → in_progress → on_hold → resolved → closed`, plus cancel)
  with illegal transitions rejected.
- **Preventive scheduling** — one-click generation of due service work orders,
  idempotent per asset/date, auto-advancing each asset's next-service date.
- Tenant console, nav entry, three permissions, `maintenance` entitlement flag
  (added to Hotel Pro + Enterprise), and 7 feature tests including cross-tenant
  isolation and the entitlement gate.

Tenant isolation held: both new tables are `BelongsToTenant` with composite
tenant-aware FKs; costs are integer minor units; every mutation is audited.

### Slice 2 — Laundry & Valet (`laundry`)

Guest and in-house laundry orders with line items (garment/linen + service type),
a server-computed total, a controlled lifecycle (`received → processing → ready
→ delivered`, plus cancel) and an optional charge-to-folio flag.

### Slice 3 — Minibar (`minibar`)

A priced minibar catalogue and consumption posting per room/location. The unit
price is snapshotted from the catalogue at posting time (the browser cannot set
the amount), with charge/void handling and no double-charging.

### Slice 4 — Concierge & Guest Requests (`concierge`)

Guest service requests (transport, dining, wake-up, amenities, …) with priority,
assignment to staff and a request lifecycle (`open → in_progress → completed`,
plus cancel), mirroring OPERA concierge / HotSOS service-request flows.

### Slice 5 — Security & Incident (`security_incident`)

Incident log with type/severity, staff assignment and an investigation lifecycle
(`reported → investigating → resolved → closed`), action-taken record and an
authorities-notified flag.

### Slice 6 — Food Safety / HACCP (`food_safety`)

Digital HACCP logging: temperature/hygiene/cleaning checks per area with a
pass/fail result (temperatures stored as integer tenths of a degree) and a
corrective-action record for failures.

### Slice 7 — Quality & Compliance (`quality_compliance`)

Audit/inspection workflow: schedule → conduct → score pass/fail (0–100) with
findings, reopenable for follow-up.

### Slice 8 — Sustainability (`sustainability`)

Utility/ESG metering: periodic electricity/water/gas/waste readings per location
with per-utility consumption totals.

## 5. Recommended delivery order for the remaining modules

Prioritised by hotel value and by how self-contained each slice is:

1. ~~**Laundry**, **Minibar**, **Concierge / guest requests**~~ — **delivered**
   (slices 2–4). Rooms-division operational suite complete.
2. **Accounts Receivable**, **Cash & Treasury**, **Budget & Cost Control**,
   **Fixed Assets**, **Tax & Fiscal** — round out Finance (AP/GL already exist).
3. **Table Reservation**, **Room Service**, **Bar Management**, **Food Safety** —
   complete restaurant operations.
4. **Revenue / Channel / Central Reservation** — higher complexity (external
   OTA/channel integration); schedule after the above.
5. ~~**Security**, **Quality**, **Sustainability**~~ — **delivered** (slices 5, 7, 8).
   Remaining depth features: **VIP Guest, Spa, Gym, Transportation, BI** — once
   the operational core is complete.

Each follows the same vertical-slice contract: additive migration, tenant-owned
models with composite FKs + negative isolation test, domain service, controller,
Blade console, nav, permissions, entitlement flag, feature tests — green on
MariaDB and Pint-clean before merge. A module's registry status flips to
`implemented` / `production_ready` **only** when its slice lands, so nothing is
ever advertised as ready before it is.

## 6. Status after increments 1–4 (23 modules delivered)

Delivered and tested: slices 1–23. Increments 1–3 (slices 1–20) are merged into
the default branch; increment 4 (slices 21–23 — Workforce Management, Food
Delivery & Tracking, BI & Analytics) is in its own PR. Full suite green at 381
tests / 1143 assertions on MariaDB, Pint clean.

**Remaining registry modules and how they should be scoped (honesty rule — do
not flip to `production_ready` until genuinely ready):**

- **Delivered in increment 4** — Workforce Management (leave requests with
  overlap guard + read-only roster over existing HR shifts), Food Delivery &
  Tracking (delivery orders with snapshot line prices + driver dispatch
  lifecycle), BI & Analytics (period P&L and revenue-by-account read live from
  the posted GL).
- **Guest Experience Portal — deliberately not shipped as a console.** The real
  value of this module is a *guest-facing* self-service channel (tokened page
  for in-stay requests). The existing Concierge module already owns the
  staff-side guest-request lifecycle, so a second admin console would duplicate
  it without adding the guest channel. Left `planned` pending a scoping decision
  on the guest-facing surface rather than shipped as a thin duplicate.
- **Need external integration or a larger scoping decision — left `planned`
  deliberately** — Channel Management (OTA/channel sync needs third-party OTA
  APIs), Revenue Management (dynamic pricing/rate optimisation), and any true
  Central Reservation/OTA distribution. A thin stub of these would misrepresent
  readiness, so they stay roadmap until scoped with real integrations.
