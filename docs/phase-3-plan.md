# Phase 3 — Hotel PMS (rooms, reservations, folios, night audit)

Builds the hotel front-desk vertical on Phase 1's tenancy/access/billing/config
and reuses the shared money helper. All tables are tenant-owned with composite
tenant-aware FKs; money is integer minor units; rates and tax are snapshotted on
the reservation.

## Scope delivered

- **Schema** (`2026_12_29_000010_create_pms_tables`): room types, rooms,
  out-of-order blocks, rate plans, guests, reservations, folios, folio postings,
  per-property business dates, night-audit runs, housekeeping tasks. Folio
  postings carry a unique `(tenant_id, source_key)` so a replayed nightly charge,
  POS transfer or payment posts **once** (PMS-08/10).
- **Services** (`app/Domain/Pms/Services`):
  - `AvailabilityService` — live availability against active reservations **and**
    out-of-order blocks; half-open `[arrival, departure)` ranges (PMS-02).
  - `RateQuoter` — nightly rate from the best rate plan (priority → specificity)
    else the room-type base rate; tax from the settings engine (PMS-03/04).
  - `ReservationService` — booking assigns a concrete room inside a locked
    transaction (`lockForUpdate`), so concurrent attempts on the last room
    serialise and exactly one wins (PMS-03, AT-03); holds with expiry; cancel /
    no-show release inventory.
  - `FrontDeskService` — check-in (atomic occupancy; dirty room blocked unless an
    authorised override), room move, stay extension (PMS-06/07).
  - `FolioService` — idempotent postings; balance always recomputed from the
    ledger (charges +, payments −) so it reconciles by construction (PMS-08).
  - `NightAuditService` — posts each in-house reservation's nightly room charge +
    tax once per business date, records arrival/overstay exceptions, then rolls
    the business date forward; a repeat run for the same date posts nothing new
    (PMS-10, AT-04).
  - `CheckoutService` — settle → close folio immutably → free + dirty the room →
    raise a cleaning task (PMS-09).
- **Access**: PMS permissions (`pms.rooms.manage`, `pms.reservations.view|
  manage`, `pms.frontdesk.operate`, `pms.folio.manage`, `pms.nightaudit.run`,
  `housekeeping.operate`) mapped to owner / manager / front desk / housekeeping.
- **Feature gating**: the front desk requires the `pms` entitlement (server-side
  via `QuotaService`).
- **Scheduler**: `betanor:expire-holds` releases expired holds every 5 minutes
  (PMS-05), on the existing single per-minute cron.
- **UI**: `/front-desk` — arrivals, in-house, book, check-in, post payment, check
  out, run night audit (Blade, inline CSS), tenant resolved from host.
- **Seed**: sample room types, rooms and rack rates for Addis Grand Hotel.

## Tests (on MariaDB)

- `PmsReservationTest` — **AT-03**: last room can't be double-booked; cancel and
  hold-expiry release inventory; out-of-order rooms excluded; back-to-back stays
  reuse a room.
- `PmsStayLifecycleTest` — **AT-04**: book → check-in → POS room-charge transfer
  (posts once) → night audit run **twice** (no duplicate) → settle → check out →
  room dirtied + cleaning task; folio reconciles to the ledger. Plus dirty-room
  check-in block + authorised override.
- `PmsIsolationTest` — **AT-01 / NFR-01**: rooms and reservations are
  tenant-scoped; a foreign reservation id is invisible.

## Notes / limits

- True multi-connection concurrency for AT-03 is enforced by row locks
  (`lockForUpdate`) in `ReservationService::book`; the test suite verifies the
  resulting invariants (sequential exhaustion, release-on-cancel) since
  `RefreshDatabase` wraps each test in a single transaction.
- Front-desk timing UAT (standard check-in under two minutes with representative
  staff/devices, SRS §6.1) needs a pilot and is out of scope for this build.
