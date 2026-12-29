# Phase 5 — Finance + reporting (FIN, RPT; closes the money side)

Adds a double-entry subledger, period control, supplier payables and finance
reporting on top of Phases 1–4. All tenant-owned; money is integer minor units;
every posted entry is immutable and balanced.

> Note: this branch also carries **Phase 4 (inventory)**, which was not included
> when PR #1 merged. This PR brings Phase 4 + Phase 5 to `main` together.

## Scope delivered

- **Schema** (`2026_12_29_000012_create_finance_tables`): ledger accounts (chart),
  accounting periods, journal entries + lines, supplier invoices. Entries are
  unique on `(tenant_id, source_key)`; supplier invoices unique on
  `(tenant_id, supplier_id, number)`.
- **Services** (`app/Domain/Finance/Services`):
  - `LedgerService` — balanced double-entry posting (Σdebit = Σcredit > 0),
    immutable, idempotent on source_key, rejected inside a locked period; chart
    provisioned lazily from defaults (FIN-01/04/06).
  - `PeriodService` — define months, lock to stop backdated postings, reopen with
    reason + actor (FIN-06).
  - `RevenuePostingService` — posts POS tenders→F&B revenue+tax, and hotel folio
    payments/AR→room/F&B revenue+tax, as balanced entries (FIN-01/04).
  - `PayablesService` — supplier invoice with PO 3-way match within tolerance,
    duplicate-invoice block, AP journal, and payment allocation (PRC-05, FIN-03).
  - `ReportService` — daily revenue, payment mix, tax collected, AP aging, and
    CSV export — all tenant-scoped (FIN-07, RPT-01).
- **Event wiring**: `OrderPaid` → `PostPosRevenue`; a new `ReservationCheckedOut`
  → `PostFolioRevenue`. Both are feature-gated on the `finance` entitlement, so
  POS/PMS stay decoupled and unaffected when finance is off.
- **Access**: finance permissions mapped to finance/accountant, owner, manager
  (reports) and auditor (read).
- **UI**: `/finance` — daily revenue, payment mix, AP aging, enter/pay supplier
  invoices, lock/reopen periods, CSV export (Blade, inline CSS).
- **Seed**: default chart of accounts + current period for Addis Grand Hotel.

## Tests (on MariaDB — 55 pass total)

- `FinanceJournalTest` — **FIN-04/06**: balanced + idempotent posting; unbalanced
  rejected; locked period blocks backdated posting; reopen allows it.
- `FinanceRevenueReportTest` — **AT-10**: a paid POS sale posts a balanced revenue
  entry via the listener; the daily-revenue report reconciles to the journal and
  never returns another tenant's rows.
- `PayablesTest` — **PRC-05**: invoice matches PO received value and posts a
  balanced payable; duplicate invoice blocked; mismatch → disputed; payment
  clears the balance.

## Deferred / honest gaps

- Full GL statements (trial balance, P&L, balance sheet — FIN-09) and fiscal
  receipt certification (FIN-08) need accountant validation and are out of scope.
- Bank/provider reconciliation (FIN-05) is modelled only via the cash/clearing
  accounts; statement import is a later slice.
