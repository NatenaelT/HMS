# Phase 4 — Inventory + recipe depletion (INV, PRC subset)

Closes the stock loop behind AT-05 (sales deplete ingredients) and AT-07
(receive → transfer → count/variance). Builds on Phases 1–3; all tables are
tenant-owned with composite tenant-aware FKs; quantities are integers in each
item's base unit, cost is integer minor units.

## Scope delivered

- **Schema** (`2026_12_29_000011_create_inventory_tables`): inventory items (with
  purchase→base conversion, cost method, min/max, negative-stock policy), stock
  locations, a signed **stock movement ledger**, recipes + components, suppliers,
  purchase orders + lines, stock counts + lines. Movements are unique on
  `(tenant_id, source_key)` so any replay posts once (INV-02).
- **Services** (`app/Domain/Inventory/Services`):
  - `StockService` — on-hand = Σ signed movements (never a stored quantity);
    idempotent `record`, negative-stock guard per item policy (INV-06),
    location-to-location `transfer`, weighted-average / last cost rolling,
    valuation and low-stock (INV-03).
  - `PurchasingService` — create PO, receive in deliveries; a line can never
    receive beyond its remaining quantity; each delivery posts goods-receipt
    movements once (PRC-03/04, INV-04).
  - `StockCountService` — open a (blind) count; an unapproved count never alters
    stock; approval snapshots system qty, computes variance and posts one
    adjustment per line; approving twice is a no-op (INV-05).
  - `RecipeService` — on a paid POS order, deplete each sold line's ingredients
    from the outlet's stock location, idempotent per order line (INV-01, AT-05).
- **POS → inventory wiring**: `PaymentService` fires an `OrderPaid` event when a
  bill is first settled; a `DepleteStockForOrder` listener runs recipe depletion
  **only when the tenant has the `inventory` entitlement** — the POS stays
  decoupled and never breaks if inventory is off.
- **Access**: inventory/procurement permissions mapped to storekeeper,
  purchasing, manager and owner.
- **UI**: `/inventory` — stock cards per location with low-stock flags, receive
  goods against a PO, open a blind count and approve it (Blade, inline CSS).
- **Seed**: ingredients, a store, opening stock and recipes for the restaurant
  tenants (Macchiato → coffee beans, Doro Wot → berbere + egg).

## Tests (on MariaDB — 48 pass total)

- `RecipeDepletionTest` — **AT-05**: paying a 2-cup order consumes 2×18 g beans
  via the OrderPaid listener; re-running depletion is a no-op.
- `InventoryPurchasingTest` — **AT-07**: partial PO receipt, over-receipt
  rejected, full receipt, transfer between stores, blind count + variance
  approved once; unapproved count doesn't move stock; ledger reconciles to
  on-hand. Plus negative-issue blocked by default.
- `InventoryIsolationTest` — **AT-01 / NFR-01**: items and movements are
  tenant-scoped.

## Deferred

- Supplier-invoice 3-way match and payables (PRC-05) belong to the finance
  module (Phase 5) and are intentionally not in this slice.
- FEFO/batch-lot and buffet production (INV-03 expiry picking, INV-07) are
  modelled only at the schema edges; full handling is a later expansion.
