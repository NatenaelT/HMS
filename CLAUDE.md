# Betanor Hospitality — working notes for agents

Multi-tenant hospitality SaaS. Laravel 13 / PHP 8.3 modular monolith on
MySQL/MariaDB. Governing spec: `docs/Betanor_Master_Prompt_V1.2.md`. Acceptance
baseline: `docs/Betanor_SRS_V1.2.md`. Current phase + scope: `docs/phase-1-plan.md`.

## Non-negotiables

- **Tenant isolation is the first rule.** Every tenant-owned model uses
  `App\Support\Tenancy\BelongsToTenant` and carries `tenant_id` with a composite
  FK to its parent. Never weaken the fail-closed scope; cross-tenant access must
  stay impossible. Add a negative test for any new tenant-owned table.
- **Never trust a browser-supplied tenant id.** Resolve the tenant from the host
  (`ResolveTenant`) and authorize via active membership (`EnsureTenantMembership`)
  + `AccessManager`. Host is never authorization.
- **Money** is integer minor units; no floats. Snapshot price/tax/terms on
  transactions. Reservations/payments/postings use idempotency keys.
- **Secrets** (Chapa keys, DB creds) stay in the environment only — never in
  source, logs, frontend or edge. `.env.example` holds placeholders.
- **No deployment and no real payments** without explicit authorisation and
  verified credentials. Chapa runs via the labelled simulator by default.
- **Report real results.** Run `php artisan test` (on MariaDB) + `vendor/bin/pint`
  and state actual output. Don't claim sandbox/integration success you didn't run.

## Conventions

- Domain code lives in `app/Domain/<Module>/`. Keep modules cohesive; cross-module
  calls go through services, not foreign Eloquent reaching.
- Tests run against the real `betanor_test` MySQL/MariaDB database
  (`phpunit.xml`), not SQLite.
- Map new work to SRS requirement IDs and acceptance tests (AT-xx).
- Build small runnable vertical slices with migrations, seeds and tests.
- **Responsiveness is a permanent standard.** Every page, table, form, dialog and
  dashboard must be mobile-first and work 320px→1920px+ with no horizontal page
  overflow. The shared system (overflow guards, auto-responsive tables, the modal/
  drawer system) lives in `public/css/betanor.css` + `public/js/betanor.js` and
  applies to all modules automatically. See `docs/responsive-standard.md` (RSP).
  Bump the `?v=` asset query in the layouts when you change those two files.

## Commands

```bash
php artisan migrate --seed
php artisan test
vendor/bin/pint
php artisan serve
```
