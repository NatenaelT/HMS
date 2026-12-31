# Phase 3 — acceptance traceability

Maps the SRS V1.2 acceptance tests (AT-01…AT-26) that bear on the Phase 3
restaurant/POS/delivery/edge scope to the automated tests that cover them, and
states plainly which acceptance criteria are **hardware- or UAT-dependent** and
therefore **not** provable in CI. Nothing automated here certifies physical
hardware, a live payment rail, or an unassisted operator pilot.

## Automated coverage (runs in `php artisan test` on MariaDB)

| AT | Scenario (abridged) | Covering test(s) |
|----|---------------------|------------------|
| AT-01 | Cross-tenant retrieval/mutation fails safely | `TenantIsolationTest`, `RestaurantIsolationTest`, `InventoryIsolationTest`, `PmsIsolationTest`, `CrmCustomerMergeTest` |
| AT-02 | Quota/module disable hides UI and denies backend | `QuotaEnforcementTest` |
| AT-05 | Dine-in → KDS → split tender → refund → shift close; stock & revenue match | `RestaurantOrderToCashTest`, `RecipeDepletionTest` |
| AT-06 | Replayed payment callback → one accounting effect | `RestaurantOrderToCashTest`, `ChapaSubscriptionBillingTest` |
| AT-09 | Edge queues offline events; replay posts once per UUID (**cloud side only**) | `Acceptance/Phase3AcceptanceTest::test_at09_edge_replay_posts_once_per_uuid` |
| AT-10 | Report filters/metrics correct, no cross-scope rows | `FinanceRevenueReportTest`, `RestaurantReportTest` |
| AT-17 | Reach limit, upgrade restores access without deploy | `QuotaEnforcementTest` |
| AT-20 | Lease tamper/expire/revoke; offline entitlement cannot elevate capacity (**cloud side only**) | `Acceptance/Phase3AcceptanceTest::test_at20_lease_is_tamper_evident_and_cannot_elevate`, `EdgeSyncTest` |
| AT-23 | Amharic label/menu publish with English fallback | `TranslationEditorTest` |
| AT-26 | Isolation across Eloquent, raw, route binding, exports | `TenantIsolationTest` |

Phase-3 restaurant depth also carries its own feature tests (floor, menu,
modifiers, order depth, receipts, QR ordering, delivery zones/tracking/POD/COD,
reporting, edge sync) — see `tests/Feature/Restaurant*`, `Delivery*`, `Qr*`,
`EdgeSyncTest`.

## NOT automatable — deferred to real-device / pilot acceptance

These require physical hardware, a live payment rail, or human operators and are
**out of scope for CI**. They must be signed off against real equipment before
any production claim.

| AT | Why it needs real resources |
|----|-----------------------------|
| AT-09 (physical half) | The on-premise edge binary + LAN terminals continuing service with the WAN disconnected, and a real restart/reconnect cycle. CI covers only the cloud-side idempotent posting. |
| AT-14 | Actual thermal printer / KDS test and payment-sandbox reconciliation on real devices; legal fiscal review. |
| AT-15 | Cashier / front-desk pilot completing tasks unassisted; timing, error-rate and satisfaction data. |
| AT-19 | Enroll a real edge, two POS terminals, waiter tablet, KDS, LAN + USB printers; disconnect WAN end-to-end; reconcile one cloud sale. |
| AT-21 | Printer station routing, cash drawer / scanner, disconnect/retry and marked reprint on real hardware. |
| AT-22 (edge half) | Real WAN outage with an attempted live Chapa confirmation; proving provisional state on physical kit. |
| AT-24 | Amharic rendering on a real POS/KDS/physical printer, or documented raster/PDF fallback. |
| 24h WAN endurance | A valid offline lease sustaining a real edge across a 24-hour interruption — not run; the lease TTL is configurable but the duration is not acceptance-tested. |

## Payments

All tenant payment flows run on the labelled Chapa **simulator**. No live
merchant credentials are configured and no real payment has been executed.
