# Phase 3 — Enterprise Restaurant POS: gap assessment

_Prepared before implementation, per the Phase 3 pre-implementation requirement.
Grounded in the actual repository state (branch `claude/project-thread-kdh8e5`),
not the module registry's coarse "implemented" flags._

## Method

Inspected `app/Domain/{Restaurant,Bar,Delivery,Inventory,Crm,FoodSafety,RoomService}`,
the restaurant migrations, `PosController`/`KdsController`/`BarController`/`DeliveryController`,
`PermissionRegistry`, `ErpModuleSeeder` and the existing restaurant tests. Verified
depth against the 67-section Phase 3 spec rather than trusting the registry status
column (which marks nearly every restaurant module `implemented` at MVP depth).

## What already exists (do NOT rebuild)

| Spec area | Existing implementation | Status |
|---|---|---|
| Multi-outlet (§3) | `Tenancy\Outlet`; menu, tables, orders carry `outlet_id` with composite FKs | Solid foundation |
| Menu & products (§6–7) | `MenuCategory`, `MenuItem`, `MenuItemVariant`, `Modifier` | MVP (see gaps) |
| POS order lifecycle (§10–12) | `OrderService` (open/addItem/void/discount/recalculate), `Order`/`OrderLine`/`OrderLineModifier`, `PosController`, `pos.blade.php` | Core working |
| Kitchen (§18–20) | `KitchenService`, `KitchenTicket`(+lines) with `station_id`, `KdsController`, `kds.blade.php`; `stations` in tenancy kernel | MVP |
| Bill / payment (§14, §25–27) | `PaymentService` (idempotency keys), `Payment`, `Refund`, `Receipt`, `Shift`, `CashMovement`, `ReceiptService`, `ShiftService` | Core working |
| Bar (§22–23) | `Bar\BarService`, `BarTab`, `BarTabItem` | MVP |
| Delivery (§33–39) | `Delivery\DeliveryOrder`(+items), `DeliveryController` (driver assign, status) | MVP |
| Recipes/inventory (§9, §40–42) | `Inventory\Recipe`, `RecipeComponent`, `StockMovement`, `StockCount`, `InventoryItem` | Foundation |
| CRM/loyalty (§44–46) | `Crm\Customer`, `LoyaltyTransaction`, `Coupon`, `Feedback`, `EventBooking`; `TableReservation` + `ReservationService` | Foundation |
| Food safety (§43) | `FoodSafety\FoodSafetyCheck` | Minimal |
| Room service (§11) | `RoomService\RoomServiceOrder`(+items) | MVP |
| Entitlements & isolation (§2, §59, §62) | `QuotaService::requireFeature`, `BelongsToTenant` fail-closed scope, `PermissionRegistry`, composite tenant FKs, `OrderEvent` audit | Strong — reuse |

## Confirmed real gaps (verified in code, not assumed)

**SECTION A — Administration**
- §4 Tables: before this increment `dining_tables` had only `available|seated`
  status, no floor/area model, no QR token, no assigned waiter, no active/reservable
  flags, and no move/combine/split/transfer operations. **← Increment 1 (this PR).**
- §4 Floor-plan editor: no visual floor-plan model. Data layer added this PR; visual editor UI is follow-up.
- §5 Operational config: shift/numbering exist; tipping, cancellation/refund policy,
  approval thresholds, prep targets, menu-availability schedules not modelled.

**SECTION B — Menu / product**
- §7 `menu_items` lacks `name_am`, descriptions, photos, prep cost, prep station,
  prep time, dietary/allergen, promo price, outlet-specific price, delivery/takeaway/
  room-service eligibility, sold-out vs available distinction.
- §8 Modifiers are flat: no modifier groups, no required/min/max selection rules.
- §9 Recipes exist in Inventory but are not linked to `MenuItem`; no food-cost/margin
  surfacing, no versioned cost snapshots on the menu item.

**SECTION C/E/F — POS / kitchen / bar depth**
- §12 No order transfer (added at table level this PR), course sequencing beyond a
  `course` int, hold/resume, or amendment change-tickets.
- §13 No fine-dining features (seat-specific orders, pairing records, guest preference
  notes with restricted access).
- §20–21 Product→station association missing (`menu_items` has no station); no expeditor workspace.
- §24 Bar beverage inventory (pours, variance, expected-vs-actual) not modelled.

**SECTION G–R — payments, QR, delivery, costing, CRM, LAN, reporting**
- §26 Tenant operational payment gateways (separate from Betanor's Chapa subscription
  account) not wired; room-charge must stay gated to verified PMS.
- §28 Reason codes / approval thresholds for voids/refunds partial.
- §29 Receipt format config, 58/80mm thermal, Amharic raster fallback not built.
- §30–32 Public QR digital menu + QR table ordering + online ordering website: QR
  token now minted per table (this PR); public menu/order endpoints not built.
- §33–39 Delivery zones, fees, rider PWA, proof-of-delivery, COD reconciliation, tracking: MVP only.
- §40–42 Automatic recipe-based ingredient consumption on order completion, food-cost %: not wired.
- §47–51 Managed LAN edge service, offline operation, sync, printer/device enrolment:
  design doc only (`docs/integration-printers-edge-offline.md`), `integration_devices` is `in_progress`.
- §52–53 Restaurant management dashboard + the full report catalogue: partial via BI module.
- §57 EN/AM coverage across POS/KDS/receipts incomplete.

## Non-negotiables honoured

- Tenant isolation: every new table/area is `BelongsToTenant` with composite
  tenant-aware FKs; a cross-tenant negative test ships with increment 1.
- Money stays integer minor units; no schema here touches money math.
- No production deploy, no real payments.

## Proposed increment roadmap (incremental, per spec §67)

1. **Floor & table management depth (§4)** — _this PR._ Areas, full status lifecycle,
   QR tokens, waiter assignment, transfer/combine, permissions, UI, tests.
2. Menu/product depth (§7–8): bilingual + descriptions + photos + eligibility +
   prep station + dietary/allergen; modifier groups with min/max/required.
3. Recipe↔menu link + automatic ingredient consumption + food cost % (§9, §41–42).
4. Order depth (§12–13): hold/resume, course sequencing, amendment change-tickets, seat-specific.
5. Payments/receipts (§26, §29): tenant gateway separation, receipt formats, thermal/Amharic fallback.
6. QR public menu & table ordering + online ordering (§30–32).
7. Delivery depth + rider PWA + POD/COD (§33–39).
8. Managed LAN edge, offline & sync, device/printer enrolment (§47–51).
9. Reporting catalogue & management dashboard (§52–53).
10. EN/AM localization sweep + Phase 3 acceptance test pass (§57, §63–66).

Each increment ships migrations + services + authorization + validation + audit +
tests, and reports real `php artisan test` (MariaDB) + `vendor/bin/pint` output.
