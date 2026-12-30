# Betanor Hospitality ERP — Phase 2 Gap Assessment

**Scope:** Phase 2 — Commercial Activation, Chapa Payment Integration and Subscription Management (Nati's spec, sections A–K, items 1–43).
**Prepared:** 2026-12-30. **Author:** Claude (Phase 2 thread).
**Rule honoured:** do **not** rebuild; preserve all Phase 1 administration, tenancy, 50-module registry, employees, permissions, branding, CMS and multilingual work. Build additively in vertical slices.

---

## 1. Pre-implementation findings

### Baseline verification (item 2, item 40.35 regression)
- Repository cloned, working branch `claude/project-thread-eioxtx` cut from `main` HEAD (`9ec29d8`).
- Stack confirmed: Laravel 13 / PHP 8.3.6 / MariaDB 10.11.
- **Full suite: `php artisan test` → 239 passed, 719 assertions (on MariaDB), ~111 s.**
- Critical gates (tenant isolation, authentication, entitlements) **pass** → per the spec, commercial activation may proceed.
- 31 migrations present; schema covers tenancy, access, commercial (plans/versions/addons/subscriptions/capacity meters), billing (invoices, payment attempts, provider events, entitlement leases), domain registry, localization, config engine, restaurant, PMS, inventory, finance, CRM (guest), deposits, HR/payroll, CMS, module registry, provisioning, onboarding, master data, notifications.

### What already exists for Phase 2 (reuse, do not rebuild)
| Area | Status | Where |
|---|---|---|
| Chapa gateway (HTTP + simulator), hosted checkout | **Built** | `app/Domain/Billing/Gateways/*`, `SubscriptionBilling.php` |
| Server-side verification, webhook signature (HMAC-SHA256), idempotent activation, replay-dedup by event id, amount/currency/ref checks | **Built** | `SubscriptionBilling::ingestWebhook/verifyAndActivate` |
| Pending-payment reconciliation (missed webhook recovery) | **Built** | `SubscriptionBilling::reconcilePending` |
| Server-priced invoice with immutable plan snapshot; integer minor units | **Built** | `BillingInvoice`, `createInvoice` |
| No-code package builder w/ versioning; add-on catalogue; capacity meters/quota; subscription admin | **Built** | `app/Domain/Commercial/*`, platform routes `/platform/packages|addons|subscriptions` |
| Self-service registration + checkout (basic) | **Partial** | `RegisterController`, `BillingController`, tests `SelfServiceRegistrationTest/BillingTest` |
| Guided tenant provisioning w/ states + retry; tenant workspace activation | **Built** | `/platform/provisioning`, `TenantProvisioningTest` |
| Tenant subscription portal (basic) + onboarding + dashboard | **Partial** | `SubscriptionPortalService`, tenant routes |
| Platform CMS (editable, localized blocks) | **Built** | `/platform/cms`, `PlatformCmsService` |
| Notifications centre + outbox; scheduler heartbeat | **Partial** | `app/Domain/Notifications`, `app/Domain/Messaging` |
| Subscription states enum (`trial/active/grace/restricted/suspended/expired/cancelled`) | **Partial** — no transition engine, no `pending_registration/pending_payment/archived` | `Subscription::ACTIVE_STATES` |

---

## 2. Gap matrix (what Phase 2 still needs)

Legend: ✅ done · 🟡 partial · ❌ missing

| # | Spec item | State | Gap to close |
|---|---|---|---|
| 3 | Commercial website (home, features, industries, testimonials, FAQ, T&C, privacy) + 10 industry landing pages, all CMS-driven | 🟡 | Only a single `landing.blade.php`. Need full marketing site fed by platform CMS; nothing hardcoded. |
| 4 | Dynamic pricing & package comparison page | 🟡 | Published plan versions exist; need public pricing/compare page with monthly/quarterly/annual, capacities, modules, add-ons, featured/promo flags, enterprise quote CTA. |
| 5 | Self-service registration (email verify, dup prevention, subdomain check, T&C, spam) | 🟡 | Harden: email verification, subdomain availability API, duplicate/abuse prevention, status tracking, admin-assisted path. |
| 6 | 10-step checkout wizard + live server-validated pricing + quotation snapshot | 🟡 | Build guided wizard; price calc strictly server-side; permanent quotation snapshot before payment. |
| 7 | Trial management (per-package policy, expiry, extension, conversion, reminders, abuse) | ❌ | New trial engine + policy config per package. |
| 8–12 | Chapa architecture, init, verification, idempotency, reconciliation | ✅ | Solid. Add: scheduled pending-verification job wiring, status taxonomy (initiated/pending/processing/verified/failed/cancelled/expired/refunded/partial/requires-reconciliation), overpayment/exception path. |
| 13 | Payment gateway admin section (status, env, masked creds, test connectivity, webhook events, retry) | ❌ | New `/platform/integrations/chapa` screen; never show full secrets. |
| 14 | Automated paid activation (receipt, modules, capacity, tenant/subdomain, owner, branding, confirmation, audit) | 🟡 | Activation exists; add receipt generation, confirmation notifications, provisioning-vs-payment separation + safe retry. |
| 15 | Tenant workspace activation (subdomain, dashboards, entitlements, branding, CMS, staff, roles, EN/AM, portal) | ✅ | Reuse Phase 1 provisioning. |
| 16 | Subscription lifecycle state machine (10 states + guarded transitions + audit) | 🟡 | Build `SubscriptionLifecycle` service; add `pending_registration/pending_payment/archived`; valid transitions + permissions + audit. |
| 17 | Renewals (monthly/quarterly/annual, renewal invoices, reminders 30/14/7/3/1d configurable) | ❌ | Renewal invoice generation + Chapa pay + configurable reminder intervals. |
| 18 | Expiration & grace policies (notify, restrict, preserve data, protect open folios) | 🟡 | `grace` state exists; need configurable policy + restriction enforcement + data-preservation guarantees. |
| 19 | Package upgrades (+modules/employees/rooms/branches/devices/storage, proration) | ❌ | Upgrade flow + configurable proration; activate only after verified payment. |
| 20 | Package downgrades (usage validation, no data deletion, end-of-period) | ❌ | Downgrade request + usage guardrails. |
| 21 | Add-on lifecycle (purchase/qty/renew/cancel/effective dates/deps) | 🟡 | Catalogue exists; add customer-facing lifecycle + entitlement application on payment. |
| 22 | Subscription invoice management (full fields, PDF, email, credit notes, numbering) | 🟡 | `BillingInvoice` exists; add full fields, configurable numbering, PDF, email, credit notes, corrections. |
| 23 | Receipt management (verified payments only, numbering, print/email, no dupes) | ❌ | New receipt entity + generation + delivery. |
| 24 | Discounts & promo codes (fixed/%/referral/corporate/first-time, server-validated) | ❌ | New no-code discount module. |
| 25 | Manual payment administration (evidence, approval, entry≠approval separation) | ❌ | New manual-payment workflow. |
| 26 | Refunds & credit notes (request/approve/partial/reconcile, provider-confirmed) | ❌ | New refund workflow; Chapa refund only where supported. |
| 27 | Betanor sales CRM (leads→opportunities→quotations→won/lost, convert to tenant) | ❌ | New platform-level CRM, **separate** from tenant guest CRM. |
| 28 | Enterprise quotations & contracts | ❌ | New quotation builder + contract attachments. |
| 29 | Customer support centre (tickets, categories, priority, SLA, satisfaction) | ❌ | New ticketing; scoped/audited platform access to tenant data. |
| 30 | Platform billing dashboard (revenue, MRR, ARR, churn, by package/category/add-on) | ❌ | New commercial dashboard with documented metric definitions. |
| 31 | Tenant subscription dashboard (package, status, invoices, receipts, usage, upgrades) | 🟡 | Extend portal: receipts, payment history, capacity usage, upgrade/renew actions. |
| 32 | Financial reports (revenue/outstanding/reconciliation/CSV/Excel/PDF) | ❌ | New report suite reconciling to verified records. |
| 33 | Notification engine (EN/AM templates for 17 events, in-app + email) | 🟡 | Extend notifications to all Phase 2 events with bilingual templates. |
| 34 | Scheduled automation (expiry/reminders/reconciliation/retry/grace, cPanel-compatible) | 🟡 | Scheduler exists; wire Phase 2 jobs, overlap/duplicate guards, status monitoring. |
| 35 | Security & financial integrity (hosted redirects, server pricing, webhook auth, idempotency, replay, rate limit, audit, secret storage, test/prod separation) | 🟡 | Core present; add rate limiting on webhooks/checkout, explicit replay tests, billing-approval permissions. |
| 36 | Mobile-first commercial interfaces | 🟡 | Ensure all new commercial pages are mobile-first. |
| 37 | Universal CRUD for Phase 2 entities (no hard-delete of posted finance/receipts/audit) | ❌ | Apply consistently; controlled cancel/reversal/credit-note/archive. |
| 38 | Updated platform navigation | 🟡 | Add Products/Billing/Sales CRM/Support/Integrations/Reports groups. |
| 39 | Updated tenant navigation (My Subscription, Support) | 🟡 | Add subscription + support menus, role/status-aware. |
| 40 | 35 acceptance tests | 🟡 | Many Phase 1 regressions pass; add Phase 2 ATs (forged webhook, wrong amount/ref, duplicate, provisioning-fail, trial expiry, renewal, up/downgrade, grace, manual payment, refund, reconciliation, CRM conversion, bilingual templates, mobile checkout). |
| 41 | Production deployment gates | — | Deferred to deploy thread; no real payments without Nati's explicit authorization. |
| 42–43 | Deliverables & incremental delivery | — | This assessment is deliverable #1. |

---

## 3. Chapa — current posture (items 8–13, 40)

- **Live mode on server** (Nati confirmed). Acceptance tests will use **Chapa TEST credentials** via environment only; **no real transactions** and **no environment flips** without Nati's approval. Existing live keys shared with other Betanor apps will **not** be replaced or invalidated.
- Default driver is the **labelled simulator** (`ChapaSimulatorGateway`) so no real money moves during CI/local.
- Mocked/simulated results will be clearly labelled as such; no claim of verified Chapa sandbox success unless run against real test keys.

---

## 4. Proposed slice roadmap (each = one PR, frontend + backend + persistence + permissions + validation + tests)

1. **Subscription lifecycle backbone** — 10-state machine, guarded transitions, audit, `pending_registration/pending_payment/archived`, trial fields (items 16, 7 foundation).
2. **Commercial website + dynamic pricing/comparison** — CMS-driven marketing pages, industry landing pages, public pricing (items 3, 4, 36).
3. **Checkout wizard + quotation snapshot + trials** — 10-step guided checkout, server-validated pricing, trial activation (items 5, 6, 7).
4. **Receipts + invoice enrichment + discounts/promo codes** (items 22, 23, 24).
5. **Renewals + grace/expiration policies + scheduled automation** (items 17, 18, 34).
6. **Upgrades/downgrades/add-on lifecycle + proration** (items 19, 20, 21).
7. **Manual payments + refunds/credit notes + reconciliation console + gateway admin** (items 12, 13, 25, 26).
8. **Sales CRM + enterprise quotations/contracts** (items 27, 28).
9. **Customer support centre** (item 29).
10. **Commercial dashboards + financial reports + notification templates + navigation** (items 30, 31, 32, 33, 38, 39).
11. **Phase 2 acceptance-test pack + security hardening** (items 35, 40).

Each slice keeps migrations additive, touches no production data, preserves tenant isolation (negative test per new tenant-owned table), and opens a PR for review.

---

## 5. Rollback plan

- All work on branch `claude/project-thread-eioxtx`; every slice is a separate PR → revert = close/revert PR, no history rewrite.
- **Migrations additive only** — new tables / nullable columns; each migration has a working `down()`. No destructive changes to Phase 1 tables.
- Chapa stays on the simulator driver by default; live keys untouched. Flipping to test/live is env-only and reversible.
- DB backup before any production migration is the deploy thread's gate (item 41); nothing here runs against production.
- Feature exposure can be gated behind the module registry / nav flags so a slice can be dark-launched and switched off without code revert.

---

## 6. Go / no-go

Phase 1 critical gates pass → **GO** to begin Phase 2 slice 1. Real-payment activation and production deploy remain **blocked** pending Nati's explicit authorization and verified Chapa test credentials (items 10, 41).
