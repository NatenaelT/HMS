# Phase 2 — Restaurant POS order-to-cash (POS, KDS)

Builds the restaurant pilot vertical on top of Phase 1's tenancy, access, billing
and config engine. All tables are tenant-owned with composite tenant-aware FKs;
money is integer minor units; tax is deterministic.

## Scope delivered

- **Schema** (`2026_12_29_000009_create_restaurant_tables`): menu catalogue
  (categories, items, variants, modifiers), floor plan (dining tables), cashier
  shifts + cash movements, orders + lines + line modifiers, kitchen tickets +
  lines, order events, payments, refunds, receipts. Payments carry a unique
  `(tenant_id, idempotency_key)` so duplicate callbacks never double-charge.
- **Services** (`app/Domain/Restaurant/Services`):
  - `OrderService` — open/add/void/discount, deterministic recompute
    (`line_total = (unit_price + Σ modifier deltas) × qty`; tax exclusive via the
    settings engine, default 15% VAT; paid/closed orders are immutable).
  - `KitchenService` — one ticket per send (POS-04); forward-only KDS flow
    New→Accepted→Preparing→Ready→Served.
  - `ShiftService` — open with float, cash in/out, close with expected-vs-counted
    variance against the cash payment ledger.
  - `PaymentService` — idempotent capture, split tender, settlement + receipt
    issue when covered, refunds bounded by the refundable balance.
  - `ReceiptService` — immutable original + clearly-marked reprints.
- **Access**: POS/KDS permissions (`pos.operate|discount|void|payment|refund|
  shift.manage`, `kds.operate`) mapped to owner/manager/waiter/cashier/kitchen.
- **Feature gating**: POS requires the `pos` entitlement, KDS requires `kds`
  (enforced server-side via `QuotaService`).
- **UI**: `/pos` and `/kds` screens (Blade, inline CSS), tenant resolved from host.
- **Seed**: sample menus + floor plans for the two fictional tenants.

## Tests (on MariaDB)

- `RestaurantOrderToCashTest` — **AT-05** dine-in → KDS → split tender → refund →
  shift close, with exact money assertions; **AT-06** duplicate payment is a no-op.
- `RestaurantIsolationTest` — **AT-01 / NFR-01** menu and orders are tenant-scoped;
  a foreign order id is invisible.

## Not runnable in this environment (hardware/UAT)

AT-19–22 (physical receipt/kitchen printers, managed LAN edge, offline device
sync) require real devices and a site network; they are out of scope for the
cloud build and need on-site UAT.
