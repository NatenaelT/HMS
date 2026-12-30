# Betanor Hospitality — Phase 1 Gap Assessment & Prioritized Plan

Version 1.0 · 30 December 2026 · maps the detailed Phase 1 SaaS Administration
Foundation brief to the current codebase. Companion to `phase-1-plan.md`.

> **Method.** Inspected the deployed repository source, 23 migrations, 18 domain
> modules, HTTP routes/controllers and the 37 test files. Established a real
> baseline: **131 tests green on MariaDB** (`php artisan test`). No production
> data was touched; all work happens on a feature branch with migrations that
> are additive and reversible.

## 1. What already exists (reuse — do not rebuild)

| Area | Status | Where |
|------|--------|-------|
| Tenancy kernel, composite FKs, fail-closed scoping | **Solid** | `app/Support/Tenancy`, `Domain/Tenancy` |
| Host resolution (central vs tenant vs unknown→404) | **Solid** | `Domain/Registry/HostResolver`, `ResolveTenant` |
| RBAC + AccessManager + append-only audit | **Solid** | `Domain/Access` |
| Plans / plan versions / features / limits / quotas | **Backend solid**, no builder UI | `Domain/Commercial` |
| Subscriptions + Chapa billing (simulator + HTTP gateway) | **Solid backend** | `Domain/Billing`, `Domain/Commercial` |
| Localization EN/AM base + tenant editor (draft/publish/rollback) | **Solid** | `Domain/Localization` |
| Branding (tenant + platform-assisted) | **Solid** | `Domain/Branding` |
| Domains / custom-host pipeline | **Solid** | `Domain/Registry`, platform domain controller |
| Platform tenant CRUD (create/edit/suspend/activate/assign plan) | **Good** | `Platform/PlatformTenantController` |
| Platform health snapshot | **Partial dashboard** | `Platform/PlatformHealthController` |
| Operational modules (PMS, POS/KDS, Inventory, Finance, CRM, HR, Web CMS) | Built (Phases 2–11) | `Domain/*` |

## 2. Gaps vs. the Phase 1 brief (what to build)

Priority: **P0** = foundational / blocks other admin work; **P1** = core admin
surface; **P2** = completeness & polish.

| # | Brief § | Gap | Priority |
|---|---------|-----|----------|
| G1 | §8 | **Central ERP Module Registry of 50 modules** with code, EN/AM names, category, icon, menu position, dependencies, permissions, release status, package availability. Today only an 11-row `feature_catalog`. | **P0** |
| G2 | §9 | **No-code package builder UI** (create/edit/duplicate/preview/publish/version). Backend versioning exists; monthly/quarterly/annual prices + setup fee + grace fields missing; no admin screens. | **P0** |
| G3 | §10 | **Add-on catalog** — no model/table/UI. | P1 |
| G4 | §6 | **Real platform dashboard** with the full stat set + filters + drill-down. Current health view is a partial snapshot. | P1 |
| G5 | §11,25 | **Subscription administration + tenant subscription portal** (assign/upgrade/downgrade/grace/invoices/payment history UI). | P1 |
| G6 | §12 | **Guided 9-step tenant provisioning wizard** with idempotent states (pending→…→completed/failed/retry). `TenantProvisioner` exists but no wizard. | P1 |
| G7 | §14 | **Platform user management** (7 platform roles, invitations, reset, deactivate, audit). | P1 |
| G8 | §21 | **Tenant module control center** (included/active/inactive/add-ons/upgrade-required, locked unpaid). | P1 |
| G9 | §16 | **Tenant onboarding wizard** (save-and-resume). | P1 |
| G10 | §18 | **Business configuration CRUD**: buildings, floors, departments, stations (properties/outlets exist; others missing). | P1 |
| G11 | §20 | **Roles & permissions UI** (tenant custom roles + permission matrix). Backend exists; no screens. | P1 |
| G12 | §15 | **Platform CMS** for `hospitality.betanor.et` (marketing site), pricing sourced from published packages. | P2 |
| G13 | §23 | **Tenant website builder** (section-based page builder; today CMS is block/field based). | P2 |
| G14 | §27 | **Configurable master data** (categories, property types, currencies, timezones, etc., platform vs tenant catalogs). | P1 |
| G15 | §28 | **In-app notification center** (outbox/NotificationService exist; no read/unread UI). | P2 |
| G16 | §29 | **Audit & activity log viewers** (platform + tenant). Backend append-only exists; no screens. | P1 |
| G17 | §32–35 | **Design system + required nav trees** (platform & tenant) fully wired, mobile-first. Partial today. | P1 (incremental) |

## 3. Prioritized build order (vertical slices, each with tests)

Each slice ships migration + model + service + controller + Blade views +
feature tests, keeping the suite green, isolation negative-tested, and `pint`
clean. One PR per slice (or small group) for reviewable increments.

1. **G1 ERP Module Registry (50 modules)** — keystone for packages, entitlements,
   module control center and navigation. *(this PR)*
2. **G2 Package builder** + price/fee/grace fields + publish/version UI.
3. **G4 Platform dashboard** (real stats, filters) + **G16 audit viewers**.
4. **G5 Subscription admin + tenant portal**, **G3 add-ons**.
5. **G6 Provisioning wizard** (idempotent states).
6. **G7 Platform users**, **G11 roles/permissions UI**, **G14 master data**.
7. **G8 Module control center**, **G9 onboarding wizard**, **G10 business config**.
8. **G12/G13 CMS/website builder**, **G15 notifications**, **G17 nav/design polish**.

## 4. Safety, backups & "going live"

- All migrations are **additive and reversible**; no destructive changes to
  existing tables or data. Negative isolation tests added for every new
  tenant-owned table.
- **Deployment to production is gated** (CLAUDE.md + brief §2, §40): it needs
  verified cPanel/DB credentials, a staging pass of the full suite, and a
  verified backup + rollback. I will not push untested changes to production and
  will request credentials/authorization at the deploy step — not before.
- Chapa stays on the **labelled simulator** until verified keys are provided.

## 5. Current acceptance coverage

131 automated tests pass on MariaDB today, covering tenant isolation, host
resolution, membership access, quota enforcement, Chapa billing, translations,
branding, self-service registration/billing and the operational modules. New
slices extend this toward the brief's 30 acceptance tests (§38).
