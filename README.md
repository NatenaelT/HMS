# Betanor Hospitality

Multi-tenant hotel, restaurant and hospitality management SaaS for Betanor General
Trading P.L.C. One Laravel 13 / PHP 8.3 modular monolith serving many isolated
tenants, designed for cPanel-compatible shared hosting with an optional managed
LAN edge.

> **Status: Phase 1 (SaaS foundation).** Local development only. This build does
> **not** deploy to any host and does **not** process real payments. See
> [`docs/phase-1-plan.md`](docs/phase-1-plan.md) for scope and the SRS/AT mapping.

Product requirements live in [`docs/Betanor_Master_Prompt_V1.2.md`](docs/Betanor_Master_Prompt_V1.2.md)
(governing spec) and [`docs/Betanor_SRS_V1.2.md`](docs/Betanor_SRS_V1.2.md)
(acceptance baseline). Implementation maps to SRS requirement IDs.

## What Phase 1 delivers

| Area | SRS | Status |
|------|-----|--------|
| Tenancy kernel (tenant→property→outlet), fail-closed scoping, composite tenant-aware FKs | §3, §7, NFR-01 | ✅ |
| RBAC (roles/permissions/scoped assignments) + append-only audit | §3.1, NFR-05 | ✅ |
| Versioned plans, feature catalogue, capacity meters, quota enforcement, idempotent metering | PLT-02/08/09 | ✅ |
| Tenant-managed EN/AM localisation: base catalogue + editor (draft/publish/rollback) | LOC-01..05 | ✅ |
| Subdomain/host registry + fail-closed host resolution | DOM-01/03 | ✅ |
| Chapa subscription billing via **labelled simulator** (invoice snapshot, server verify, idempotent activation) | BIL-01..06 | ✅ (simulator) |
| Database cache/queue/sessions + per-minute scheduler heartbeat + billing reconciliation | HST-03/05 | ✅ |
| Edge lease / enrolment data contracts | EDGE-05 | ✅ (schema only) |

Acceptance coverage (automated): **AT-01, AT-02, AT-06, AT-16, AT-18, AT-23, AT-25 (smoke), AT-26.**

## Requirements

- PHP 8.3+ with `pdo_mysql`, `mbstring`, `openssl`, `curl`, `intl`
- Composer
- MySQL 8 or MariaDB 10.6+
- Node 18+ (asset build only; **never** required at runtime)

## Local setup

```bash
composer install
cp .env.example .env
php artisan key:generate

# Create databases + a least-privilege user (adjust names/passwords locally):
#   CREATE DATABASE betanor      CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
#   CREATE DATABASE betanor_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
# then set DB_DATABASE / DB_USERNAME / DB_PASSWORD in .env

php artisan migrate --seed
php artisan serve
```

The seed creates two **fictional** tenants, a platform admin, plans and the EN/AM
catalogue. Demo logins (password `password` — rotate before any real use):

| Who | Email | Host (local) |
|-----|-------|--------------|
| Platform admin | `platform@betanor.test` | `hospitality-admin.betanor.et` |
| Addis Grand Hotel owner | `owner@addisgrand.test` | `hotel.betanor.et`, `addisgrand.betanor.et` |
| Lalibela Café owner | `owner@lalibelacafe.test` | `lalibelacafe.betanor.et` |

For host-based routing locally, point the hosts at `127.0.0.1`, e.g. add to
`/etc/hosts`:

```
127.0.0.1 hotel.betanor.et addisgrand.betanor.et lalibelacafe.betanor.et hospitality-admin.betanor.et hospitality.betanor.et
```

Then open `http://hotel.betanor.et:8000/`. (`localhost` also resolves to the
first tenant for convenience.)

## Tests

Integration/isolation/concurrency tests run against **real MySQL/MariaDB**
(SRS §7), not SQLite. `phpunit.xml` points at the `betanor_test` database.

```bash
php artisan test            # full suite
vendor/bin/pint             # code style
```

## Chapa payments

Phase 1 uses a clearly-labelled **non-production simulator** (`CHAPA_DRIVER=simulator`)
that never contacts Chapa and never moves money. No sandbox success is claimed.
To wire the real sandbox later, see
[`docs/chapa-setup.md`](docs/chapa-setup.md). Secrets stay in the environment /
secret manager only.

## Scheduler (cPanel pattern)

A single per-minute cron drives everything:

```
* * * * * /path/to/php /home/account/betanor/artisan schedule:run
```

It records a heartbeat each minute (`betanor:heartbeat`) and reconciles pending
Chapa payments every five minutes. See [`deploy/cpanel.md`](deploy/cpanel.md).

## Backup & recovery

Phase 1 is local-only; production backup/restore is defined but not executed
until a hosting phase is authorised. See [`deploy/cpanel.md`](deploy/cpanel.md)
for the documented backup/restore approach and its limits (no PITR/SLA claims
until verified on the chosen host).

## Project layout

```
app/Domain/        Access, Tenancy, Commercial, Billing, Localization, Registry
app/Support/       Tenancy (context + scoping), Localization helpers
app/Http/          Controllers + middleware (ResolveTenant, EnsureTenantMembership)
database/          migrations, seeders
docs/              spec, architecture, Phase 1 plan, Chapa setup
deploy/            cPanel deployment + cron notes
tests/Feature/     acceptance-mapped tests (run on MariaDB)
```
