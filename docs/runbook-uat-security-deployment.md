# Runbook — UAT, security/load hardening & cPanel deployment

**Status:** planning document. Deployment to live hosting requires separate
explicit authorization and verified credentials. Nothing here is executed
automatically; no production action without Nati's go-ahead.

## 1. User acceptance testing (UAT)

Run against a seeded staging copy, per SRS acceptance IDs.

- Script one end-to-end scenario per module and map it to its AT-xx:
  tenancy/isolation (AT-01), access (AT-02), POS order→pay→KDS (AT-03/04),
  recipe depletion (AT-05), PMS reserve→check-in→folio→check-out→night audit
  (AT-06/08), purchasing/receiving (AT-07), finance revenue + reports (AT-09/10),
  public booking + QR menu (WEB), CRM merge/loyalty/consent/events, deposits,
  HR/payroll, CMS publish.
- Capture: tester, date, data used, expected vs actual, pass/fail, defects.
- Exit criteria: all critical paths pass; no open high-severity defects.

## 2. Security hardening

- **Secrets:** confirm none in source/logs/frontend; all in env. Rotate the
  cPanel/DB/Chapa credentials that were shared in chat earlier.
- **Tenant isolation:** the fail-closed scope + negative tests are the baseline;
  add a pen-test pass probing cross-tenant access via every public and console
  route.
- **AuthZ:** verify every console route is behind `auth` + `tenant.member` +
  `AccessManager`; public routes are feature-gated only and never trust a
  browser-supplied tenant id (host resolves tenant).
- **Transport:** HTTPS only; HSTS; secure/session cookies; CSRF on all forms.
- **Headers/limits:** CSP, rate limiting on auth and public booking, input size
  caps.
- **Dependencies:** `composer audit`; pin and review.
- **Backups:** automated DB backups + tested restore before go-live.
- Run the repo's `security-review` over the diff before release.

## 3. Load / performance

- Define targets (concurrent users, bookings/min, KDS latency).
- Load-test the hot paths (availability search, order settle, public booking).
- Check N+1s on console list pages; add indexes where the plan shows scans.
- Verify the scheduler heartbeat and any queued jobs under load.

## 4. cPanel deployment (ouzo.hostns.io / hotel.betanor.et)

> Requires explicit authorization + verified, rotated credentials. Do not run
> without Nati's go-ahead.

1. Provision MySQL/MariaDB DB + user; set DB env vars.
2. PHP 8.3 enabled; document root → Laravel `public/`.
3. Deploy build (git or release artifact); `composer install --no-dev -o`.
4. Set `.env` (production): `APP_ENV=production`, `APP_DEBUG=false`, app key,
   DB, `CHAPA_DRIVER=simulator` until live payments are authorized,
   `BETANOR_MESSAGING_DRIVER=simulator` until a transport is wired.
5. `php artisan migrate --force`; seed only reference data (not demo tenants) in
   production.
6. `config:cache route:cache view:cache`; set up the scheduler cron
   (`schedule:run` each minute) and a queue worker if async messaging is on.
7. Smoke test: tenant host resolves, login, one booking, finance report.
8. Set up TLS, backups, log rotation, and an uptime check.

## 5. Go / no-go

Go only when: UAT exit criteria met, security checklist clear, backups tested,
secrets rotated and out of source, and Nati has authorized the specific deploy.
