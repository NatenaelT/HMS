# Phase 1 — SaaS Administration Foundation: status & go-live readiness

_Last updated: 2026-12-30. Baseline: `docs/Betanor_SRS_V1.2.md`, scope:
`docs/phase-1-plan.md`, gaps: `docs/phase-1-gap-assessment.md`._

This Phase 1 effort added the **multi-tenant SaaS administration foundation**
(brief §6–§21) on top of the existing operational core, built as independent,
fully-tested vertical slices. Every slice shipped with a migration (where
needed), domain service, controller, Blade UI, and feature tests, keeping the
suite green on MariaDB throughout.

**Current test baseline: 202 passing tests / 621 assertions on MariaDB;
`vendor/bin/pint` clean.** No production deploy has been performed.

## 1. Delivered slices

| # | Brief | Capability | PR |
|---|-------|-----------|----|
| 1 | §8 | Central ERP module registry — 50 modules, EN + Amharic, categories, release/implementation status, dependencies, entitlement feature keys, add-on pricing | #11 |
| 2 | §9 | No-code subscription **package builder** with draft/published/retired versioning, optional (add-on) features, pricing tiers | #12 |
| 3 | §6/§29 | **Platform dashboard** with live DB metrics (tenants, MRR/ARR, subscriptions) + append-only **audit-log viewer** | #13 |
| 4 | §10 | **Add-on catalog** (10 seeded add-ons, plan attachments) | #14 |
| 5 | §11 | **Subscription administration** — change plan, extend grace, state transitions, invoice generation | #15 |
| 6 | §12 | Idempotent **tenant provisioning** record + wizard (replayable by source key) | #16 |
| 7 | §14 | **Platform user management** — 6 platform roles + super admin, invite/deactivate/reset | #17 |
| 8 | §21 | Tenant **module control center** — active / coming-soon / add-on / upgrade-required / roadmap per plan | #18 |
| 9 | §18 | Tenant **business configuration** — properties → buildings → floors, outlets → stations, departments | #19 |
| 10 | §20 | Tenant **roles & permissions** — custom roles from the tenant-grantable catalogue (platform perms never grantable) | #20 |
| 11 | §19 | Tenant **staff & memberships** — invite, assign tenant roles, enable/disable, password reset | #21 |
| 12 | §16, §18 | Tenant **onboarding wizard** (resumable, auto-detecting) + **business-profile** editor | #23 |
| 13 | §17 | Tenant **dashboard** — subscription, capacity, modules, onboarding progress, activity | #23 |
| 14 | §25 | Tenant **subscription portal** — included/optional modules, add-ons, capacity, payment history | #23 |
| 15 | §27 | Platform **master-data** console — 14 reference catalogues, EN + Amharic | #23 |
| 16 | §28 | In-app **notifications center** — per-user read/unread, tenant/platform fan-out | #23 |
| 17 | §15 | Platform **marketing CMS** — draft/publish/unpublish/rollback | #23 |
| 18 | §23 | Tenant **website builder** — section-based pages; booking/ordering gated on entitlement | #23 |

## 2. Architecture adherence (non-negotiables)

- **Tenant isolation held throughout.** New tenant-owned tables (`buildings`,
  `floors`, plus the module registry and provisioning tables) use
  `BelongsToTenant` and composite tenant-aware foreign keys. Negative
  cross-tenant tests were added for every new tenant-owned table.
- **Host is never authorization.** Every tenant console resolves the tenant
  from the host (`ResolveTenant`) and authorizes via active membership +
  `AccessManager`; `platform.*` permissions can never be granted to a tenant
  role; a browser-supplied parent/role/membership id is validated inside the
  acting tenant (clean 404, never a raw FK error).
- **Money** stays integer minor units; package/add-on pricing and MRR/ARR use
  no floats.
- **Audit**: all administrative mutations call `Audit::record(...)`
  (append-only).
- **Secrets** remain environment-only; `.env.example` holds placeholders.

## 3. Schema additions (ERD delta)

New tables: `erp_modules`, `erp_module_dependencies`, `addons`, `addon_plan`,
`tenant_provisionings`, `buildings`, `floors`. Extended: `plans`,
`plan_versions`, `plan_version_features` (package builder); `departments`,
`stations` (code/status). All children carry `tenant_id` + `unique(tenant_id,
id)` for composite FKs where tenant-owned.

## 4. New permissions

Platform: `platform.users.manage`, `platform.audit.view`. Tenant:
`modules.view`, `structure.view`, `structure.manage`, `tenant.users.manage`
(all granted to the relevant system roles via `PermissionRegistry`, provisioned
by `RoleProvisioner`).

## 5. Deferred to a later phase (not yet built)

These brief sections are **not** part of the 11 shipped slices and remain open:

- §16 Guided tenant **onboarding wizard** (self-service first-run flow). Backend
  provisioning exists (§12); the guided UI does not.
- §17 Richer tenant **dashboard** (operational KPIs). A basic signed-in overview
  exists on the landing page.
- §15 Platform **CMS** (marketing pages). Tenant CMS exists.
- §23 Tenant **website builder** (beyond current branding/CMS).
- §25 Tenant **self-service subscription portal** (plan change/upgrade UI).
  Admin-side subscription control exists (§11); self-service billing exists for
  signup.
- §27 **Master data** console, §28 **notifications center** (messaging outbox
  exists at the service level).
- §37 Demo tenants exist (`addisgrand`, `lalibelacafe`); the full §38 AT-01…30
  acceptance matrix is partially covered by the current suite.

## 6. Go-live readiness

Deployment target and the full procedure are already documented in
`docs/runbook-uat-security-deployment.md` (§4 cPanel deploy, §5 go/no-go) and
`docs/integration-chapa-live.md`. **Per the project non-negotiables, no deploy
and no real payments happen without Nati's explicit authorization and verified,
rotated credentials.** Chapa stays on the labelled simulator until live
payments are separately authorized.

### What is needed from Nati before going live

1. **Authorization** to deploy the current branch to the cPanel target
   (`ouzo.hostns.io` / `hotel.betanor.et`).
2. **Verified production credentials** (set in the server environment only, never
   committed): MySQL/MariaDB DB + user, `APP_KEY`, mail transport, and — only if
   live billing is authorized — real `CHAPA_SECRET_KEY` / `CHAPA_WEBHOOK_SECRET`.
3. **Backup + rollback confirmation**: a verified DB dump taken immediately
   before `php artisan migrate --force`, and a tagged release/commit to roll back
   to. Migrations are additive (new tables + nullable columns) and do not drop or
   rewrite existing data.
4. **Staging pass**: run UAT (runbook §1) and the security checklist (§2) against
   a staging copy before promoting to production.

### Deploy outline (from the runbook, once authorized)

`composer install --no-dev -o` → production `.env` (`APP_ENV=production`,
`APP_DEBUG=false`, `CHAPA_DRIVER=simulator` until authorized) → `php artisan
migrate --force` (reference seeds only, **not** demo tenants) →
`config:cache route:cache view:cache` → scheduler cron + queue worker → smoke
test (tenant host resolves, login, booking, finance report) → TLS, backups, log
rotation, uptime check.
