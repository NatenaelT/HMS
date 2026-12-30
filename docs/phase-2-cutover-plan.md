# Phase 2 — Production Cutover & Go-Live Plan (§41)

**Status: REVIEW DOCUMENT ONLY.** Nothing in this plan has been executed. No
deploy has been performed and Chapa remains on the labelled **simulator**. Every
step below waits on Nati's explicit sign-off and verified live credentials.

Prepared: 2026-12-30 · Owner: Nati (go/no-go) · Scope: Betanor Hospitality Phase 2 commercial activation.

---

## 0. Where things stand

- All Phase 2 code (spec items 1–43) is merged to `main` across PRs #25, #28, #30.
- Full test suite: **333 passing** (1,078 assertions) on MariaDB; `vendor/bin/pint` clean.
- Chapa driver is `simulator` by default (`config/betanor.php` → `chapa.driver`,
  env `CHAPA_DRIVER`). The live/real adapter (`ChapaHttpGateway`) is wired but is
  **only** selected when `CHAPA_DRIVER` is `live`/`test` *and* real keys are present.
- Secrets (`CHAPA_SECRET_KEY`, `CHAPA_WEBHOOK_SECRET`) are read from the
  environment only — never in source, logs, or frontend. `.env.example` holds
  blank placeholders.
- ⚠️ **Deploy path is not yet sanctioned.** The old automated pipeline is
  blocked; a production deploy currently needs either Remote Control on Nati's
  Mac or a documented cPanel runbook. This is being resolved in the deploy
  thread and is a prerequisite for Step 6.

---

## 1. Acceptance-test results (evidence)

| Area | Coverage | Result |
|------|----------|--------|
| Chapa verify/activate, forged webhook, wrong amount/ref, duplicate | `ChapaSubscriptionBillingTest` | ✅ pass |
| Checkout quotation (server-priced), trials | `CheckoutQuotationTest` | ✅ pass |
| Lifecycle state machine, renewals, grace/expiry sweep | `SubscriptionLifecycleTest`, `SubscriptionMaintenanceTest` | ✅ pass |
| Plan change / proration / scheduled downgrade | `PlanChangeTest` | ✅ pass |
| Manual payments, refunds, credit notes (separation of duties) | `ManualPaymentAndRefundTest` | ✅ pass |
| Add-on lifecycle + entitlement after payment | `TenantAddonLifecycleTest` | ✅ pass |
| Sales CRM → convert to tenant (idempotent) | `SalesPipelineTest` | ✅ pass |
| Support tickets, SLA, isolation | `SupportTicketTest` | ✅ pass |
| Billing dashboard + financial reports + reconciliation | `CommercialDashboardTest` | ✅ pass |
| Bilingual EN/AM notifications | `NotificationTemplatesTest` | ✅ pass |
| Cross-module Phase 2 acceptance pack | `Phase2AcceptanceTest` (12 AT scenarios) | ✅ pass |

**Action before go-live:** re-run `php artisan test` on the production-equivalent
MariaDB and attach the output. Do not treat sandbox runs as production evidence.

---

## 2. Chapa live-vs-test credential verification

Do **not** change `CHAPA_DRIVER` until all of the following are confirmed:

1. Confirm the live Chapa merchant account and that its keys belong to Betanor
   Hospitality — **not** reused from another Betanor app (reusing/replacing keys
   another app depends on is prohibited).
2. Obtain the live `CHAPA_SECRET_KEY` and `CHAPA_WEBHOOK_SECRET` from Chapa's
   dashboard; place them in the **production environment only**. Never commit,
   log, or paste them into the console UI.
3. Verify the keys with a **test-mode** transaction first (`CHAPA_DRIVER=test`
   against test keys) end-to-end before any live key is installed.
4. Use the platform **Chapa integration** screen (`/platform/integrations/chapa`)
   to confirm the driver/environment and that only the last 4 of the secret are
   ever displayed (the full secret is never rendered).
5. Record who holds the keys and the rotation plan.

---

## 3. Webhook & HTTPS checks

- **Webhook endpoint:** `POST https://hospitality.betanor.et/billing/chapa/webhook`
  (billing host). Register this exact URL in the Chapa dashboard.
- Confirm valid TLS on `hospitality.betanor.et` and `hospitality-admin.betanor.et`
  (and tenant subdomains) — no mixed content, HSTS as configured.
- Confirm signature validation: webhook is authenticated by HMAC against
  `CHAPA_WEBHOOK_SECRET`; a forged or missing signature must be rejected
  (already covered by tests — re-verify live with a Chapa test event).
- Confirm the **browser return URL is never treated as proof of payment** —
  activation only happens via server-side verification.
- Confirm reconciliation job (`reconcilePending`) is scheduled and the daily
  maintenance command runs (renewals, reminders, sweep, scheduled plan changes).

---

## 4. Backup & rollback

**Before any deploy or driver change:**

1. Full database backup of production MariaDB (verified restorable).
2. Snapshot current `.env` (securely) and the current released code revision
   (git SHA on `main`).
3. Record the current `CHAPA_DRIVER` value (expected: `simulator`) so it can be
   restored.

**Rollback triggers & steps:**
- If a live payment misbehaves: set `CHAPA_DRIVER=simulator`, clear config cache,
  and stop taking real payments immediately.
- If the release is bad: redeploy the previous git SHA and restore `.env`.
- All Phase 2 migrations are **additive** (new tables/columns only) — no
  destructive schema changes — so a code rollback does not require a down-migration;
  if needed, the new tables can be left in place harmlessly.

---

## 5. Deploy steps (code)

> Blocked on a sanctioned deploy path (see §0). Fill in once the deploy thread
> confirms Remote Control or the cPanel runbook.

1. Put the app in maintenance mode (if the runbook supports it).
2. Pull `main` at the agreed SHA; `composer install --no-dev --optimize-autoloader`.
3. `php artisan migrate --force` (additive only).
4. `php artisan config:cache route:cache view:cache`.
5. Verify the app serves and `/platform/health` is green.
6. Leave `CHAPA_DRIVER=simulator` at this point — **do not flip to live yet**.
7. Exit maintenance mode.

---

## 6. Real-payment go-ahead point (explicit gate)

**STOP. This is the single irreversible step and requires Nati's explicit "yes".**

Only after §1–§5 are complete and signed off:

1. Set `CHAPA_DRIVER=live` and install live keys in the production environment.
2. `php artisan config:cache`.
3. Run **one** small, real end-to-end transaction with a real card/account and
   immediately verify: invoice paid, subscription activated, receipt issued,
   webhook received and signature-validated, reconciliation clean.
4. If anything is off, invoke the §4 rollback at once.
5. Monitor the first live renewals and the billing dashboard
   (`/platform/billing-dashboard`) for the first cycle.

---

## 7. Sign-off

| Gate | Owner | Status |
|------|-------|--------|
| Acceptance tests re-run on prod-equivalent DB | Nati | ☐ |
| Live Chapa credentials verified & isolated | Nati | ☐ |
| Webhook URL + HTTPS confirmed | Nati | ☐ |
| Backup taken & rollback rehearsed | Nati | ☐ |
| Sanctioned deploy path available | deploy thread | ☐ |
| **Flip Chapa to live (real payments)** | **Nati — explicit** | ☐ |
