# Betanor Hospitality — consolidation summary (v1)

State of the build after Phases 1–7. All figures below reflect a real run:
**67 feature tests pass, 182 assertions, on MariaDB; `vendor/bin/pint` clean.**
Local development only — no deployment, no real payments.

## Modules complete (mapped to SRS)

| Module | SRS | What runs today | Key acceptance |
|---|---|---|---|
| Platform / tenancy | PLT, NFR-01 | Tenants, hosts, fail-closed tenant scope, composite FKs | AT-01 |
| Admin / access | ADM | Roles, permissions, membership-based authz | AT-02 |
| Billing / commercial | PLT | Plans, versions, entitlements, quota + feature gates | — |
| Config / localization | ADM | Versioned config, EN/AM translations | — |
| Restaurant POS / KDS | POS, KDS | Orders, discounts, voids, tenders, kitchen tickets | AT-03, AT-04 |
| Hotel PMS | PMS | Rooms, rates, reservations, check-in/out, folios, night audit | AT-06, AT-08 |
| Inventory | INV, PRC (subset) | Stock ledger, recipes, depletion on sale, purchasing, counts | AT-05, AT-07 |
| Finance / reporting | FIN, RPT | Double-entry subledger, period lock, payables, reports + CSV | AT-09, AT-10 |
| Deposits | FIN | Reservation / event deposits held as a liability (not revenue) until consumed | — |
| HR & payroll | CRM-05, CRM-06 | Staff directory, shift scheduling, payroll (Ethiopian PAYE + pension) posting to the subledger | — |
| Public portal | WEB | Guest booking, booking lookup, QR digital menu | AT-11 (WEB-02/03/06) |
| Website CMS | WEB | Editable, localized public-site content blocks (published-only) | — |
| CRM / loyalty / events | CRM-01..04 | Profiles + merge, loyalty ledger, coupons, consent gate, venue events | AT-01 (scoped) |

Cross-module flow is event-driven and feature-gated: `OrderPaid` →
inventory depletion + POS revenue posting; `ReservationCheckedOut` → folio
revenue posting.

## Deferred — honest gaps (not built)

- **Payroll tax tables** — the Ethiopian PAYE schedule and pension rates are
  the published statutory figures and editable, but a tenant's accountant
  should confirm current bands; no automatic statutory updates.
- **Real email/SMS delivery** — the consent-driven outbox and transport
  contract are built and run through a labelled *simulator*; a real provider
  adapter (with verified credentials) is not wired.
- **CMS depth** — tenants can author/publish localized content blocks (hero,
  about) shown on the public portal; a full page-builder / media library / menu
  editor is not built (fixed templates with editable blocks).
- **Printers, LAN edge, offline/queued operation** — deferred per direction.
- **Real Chapa payments** — simulator only; live keys never in source.
- **Formal UAT / load / security hardening passes.**

## How to run

```bash
php artisan migrate:fresh --seed
php artisan test        # 67 pass on MariaDB
vendor/bin/pint         # clean
php artisan serve
```
