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

## 5. Recommended delivery order for the remaining modules

Prioritised by hotel value and by how self-contained each slice is:

1. **Laundry**, **Minibar**, **Concierge / guest requests** — small, high-use
   operational modules that complete the rooms-division suite.
2. **Accounts Receivable**, **Cash & Treasury**, **Budget & Cost Control**,
   **Fixed Assets**, **Tax & Fiscal** — round out Finance (AP/GL already exist).
3. **Table Reservation**, **Room Service**, **Bar Management**, **Food Safety** —
   complete restaurant operations.
4. **Revenue / Channel / Central Reservation** — higher complexity (external
   OTA/channel integration); schedule after the above.
5. **VIP Guest, Spa, Gym, Transportation, Security, Quality, Sustainability, BI** —
   depth features once the operational core is complete.

Each follows the same vertical-slice contract: additive migration, tenant-owned
models with composite FKs + negative isolation test, domain service, controller,
Blade console, nav, permissions, entitlement flag, feature tests — green on
MariaDB and Pint-clean before merge. A module's registry status flips to
`implemented` / `production_ready` **only** when its slice lands, so nothing is
ever advertised as ready before it is.
