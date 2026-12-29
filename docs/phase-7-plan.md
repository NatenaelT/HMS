# Phase 7 — CRM, loyalty & events (CRM)

Scope: guest profiles, duplicate merge, a loyalty points ledger, coupons,
feedback triage and venue event bookings. Built on the Phase 1–6 branch.

## Delivered (SRS acceptance IDs)

- **CRM-01 — guest profiles + duplicate merge.** `customers` table (consent
  flags, `merged_into_id`). `CustomerService::merge` re-points loyalty,
  feedback and event references to the survivor, folds consent forward, marks
  the duplicate merged and writes an audit entry. Tenant-scoped (AT-01 negative
  test). Tests: `CrmCustomerMergeTest`.
- **CRM-02 — loyalty & coupons.** `loyalty_transactions` as a signed ledger
  (balance = Σ points); earn/redeem idempotent on `(tenant_id, source_key)`;
  redemption cannot overdraw. `coupons` with active window + `max_redemptions`;
  `redeemCoupon` is atomic (row lock) and half-up for percent discounts. Tests:
  `CrmLoyaltyTest`.
- **CRM-03 — consent gate.** `ConsentGate` separates marketing (requires
  opt-in) from service/transactional contact. Single decision point for any
  future channel. Tests: `CrmConsentTest`.
- **CRM-04 — venues & events.** `venues` + `event_bookings`; `EventService::book`
  rejects overlapping active bookings for a venue (half-open interval, row lock
  for concurrency), frees the slot on cancellation. Tests: `CrmEventBookingTest`.

## Console & gating

`/crm` console (guests, merge, coupons, feedback, venues/events). Customer,
loyalty and feedback actions gated on the `loyalty` entitlement; venues/events
on `events`. Permissions added to `PermissionRegistry` and mapped to owner,
manager and front-desk roles. Demo data via `CrmDemoSeeder` (Addis Grand).

## Deferred (honest gaps)

- CRM-05 staff directory / scheduling and CRM-06 payroll — not started.
- Outbound email/SMS delivery (the consent gate exists; no transport wired).
- Campaign/segmentation tooling beyond consent flags.
