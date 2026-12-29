# Betanor Hospitality — Architecture & Phase 1 Plan

Version 1.0 · 29 December 2026 · maps to Master Prompt V1.2 §10 and SRS V1.2.

This is the required first-response artifact: architecture decision summary,
repo/module map tied to SRS IDs, conceptual ERD, access model, key assumptions /
decisions needing approval, threat model summary, and the Phase 1 backlog with
acceptance criteria.

---

## 1. Architecture decision summary

| Decision | Choice | Rationale (SRS) |
|----------|--------|-----------------|
| Platform shape | Single **Laravel 13 / PHP 8.3 modular monolith** | §8 — atomic booking/stock/finance, low ops overhead; extract later via module contracts |
| Frontend | Blade + Livewire + Alpine + Tailwind, installable PWA, assets prebuilt | §2 — no production Node server |
| Database | **MySQL/MariaDB InnoDB, utf8mb4** | §7 — composite tenant keys; real-engine tests; SQLite dev-only |
| Cache/queue/session | **Database drivers**; one per-minute Artisan scheduler; bounded jobs | §2, HST-03 — no Redis/daemon on shared hosting |
| Tenancy | tenant→property→outlet→dept/station; active tenant from verified membership | §3 — never trust a browser tenant id |
| Isolation | composite tenant-aware FKs **+** policies **+** scoped repos **+** least-privilege DB role **+** fail-closed global scope | §7, NFR-01 — MySQL has no RLS; no single mechanism trusted alone |
| Payments | Chapa for Betanor subscriptions; **labelled simulator** until verified keys | §4, BIL-08 |
| Hosting | cPanel-compatible; LAN edge is a separate installable service | §8.7, EDGE |

**Alternatives explicitly rejected for this baseline:** Next.js/NestJS/PostgreSQL/
Redis stack (superseded by the ESPHO cPanel baseline, Master Prompt §2);
microservices (premature — monolith with module boundaries first).

## 2. Repo / module map → SRS IDs

```
app/Domain/
  Tenancy/        tenant, property, outlet, dept, station, membership   §3, §7
  Access/         roles, permissions, assignments, audit, AccessManager ADM, §3.1, NFR-03/05
  Commercial/     plans, versions, features, meters, limits, quotas     PLT-02/08/09, §4
  Billing/        invoices, attempts, provider events, Chapa gateways   BIL-01..09, §6.7
  Localization/   locales, base catalogue, tenant versions, editor      LOC-01..12
  Registry/       domains (host registry), edge sites, devices          DOM, EDGE
app/Support/Tenancy/   TenantContext + BelongsToTenant (fail-closed)    §7, NFR-01
app/Http/Middleware/   ResolveTenant, EnsureTenantMembership            DOM-03, §3.1
```

Future-phase modules (PMS, POS, KDS, Inventory, Procurement, Finance, CRM, Web/CMS,
Reports, Edge runtime) attach under `app/Domain/` with their own migrations, keys
and tests in Phases 2–5.

## 3. Conceptual ERD (Phase 1 tables)

**Control plane:** `tenants` · `plans` · `plan_versions` · `feature_catalog` ·
`plan_version_features` · `capacity_meters` · `plan_version_limits` ·
`subscriptions` · `subscription_limit_overrides` · `usage_meter_events` ·
`billing_invoices` · `payment_attempts` · `provider_events` ·
`entitlement_leases` · `domains` · `edge_sites` · `device_enrollments`.

**Access:** `users` · `memberships` · `roles` · `permissions` · `permission_role`
· `role_assignments` · `platform_role_user` · `audit_events`.

**Organisation:** `properties` · `outlets` · `departments` · `stations` ·
`settings_versions`.

**Localisation:** `locales` · `base_translation_keys` · `base_translation_values`
· `tenant_translation_versions` · `tenant_translation_entries` ·
`user_locale_preferences`.

Key invariants:
- Every tenant-owned child has `tenant_id` and a **composite FK** `(tenant_id, parent_id) → parent(tenant_id, id)` so cross-tenant parents are impossible at the DB layer (verified by `TenantIsolationTest`).
- Money is stored in **integer minor units**; no floats.
- Idempotency via unique keys: `usage_meter_events(tenant, meter, source_key)`, `payment_attempts(tx_ref)`, `provider_events(provider, event_id)`.

## 4. Access / permission model

- Global identity (`users`) + explicit per-tenant `memberships`. Access is granted only through an **active** membership (§3.1).
- Check = **role + action + resource + scope + feature entitlement + quota**, deny by default.
- Platform roles (`tenant_id` null) are held via `platform_role_user`, independent of tenants. Tenant roles are per-tenant; tenants build custom roles from granted permissions.
- Enforcement points: HTTP routes, controllers (explicit `AccessManager` checks), `ResolveTenant` + `EnsureTenantMembership` middleware; Livewire/API/jobs follow the same checks as they are added.
- Host is a routing hint only, never authorization (`EnsureTenantMembership`).

## 5. Threat model summary (Phase 1 focus)

| Threat | Mitigation | Test |
|--------|------------|------|
| Cross-tenant read via id/scope | fail-closed global scope + composite FKs + least-privilege DB role | `TenantIsolationTest` (AT-01/26) |
| Cross-tenant write | `creating` guard refuses foreign `tenant_id` | `TenantIsolationTest` |
| Host manipulation / unknown host | server-side resolution, fail-closed 404 | `HostResolutionTest` (AT-18) |
| Access without membership | `EnsureTenantMembership` 403 | `MembershipAccessTest` (AT-13) |
| Forged / replayed webhook | HMAC signature check + `provider_events` dedupe + invoice-paid guard | `ChapaSubscriptionBillingTest` (AT-06/16) |
| Wrong amount / currency | server verify compares to stored invoice snapshot | `ChapaSubscriptionBillingTest` |
| Translation tampering across tenants | tenant-scoped versions; protected/unknown keys rejected | `TranslationEditorTest` (AT-23) |
| Audit tampering | append-only model (no update/delete) | enforced in `AuditEvent` |

Deeper security review (dependency/static scan, IDOR sweep, session fixation,
upload handling) is scheduled before any production phase (SRS §10.2).

## 6. Phase 1 backlog & acceptance

| # | Item | Acceptance | SRS/AT |
|---|------|-----------|--------|
| 1 | Laravel/MySQL scaffold, DB cache/queue/session, scheduler heartbeat | app boots; heartbeat recorded; migrations run on MariaDB | AT-25 (smoke), HST-03 |
| 2 | Tenancy kernel + composite keys + fail-closed scoping | cross-tenant read/write refused; no-context query throws | AT-01/26, NFR-01 |
| 3 | RBAC + audit | non-member 403; disabled membership 403; audit append-only | AT-13 |
| 4 | Two fictional tenants with separate admins | seeded, isolated brands/locales | PLT-01 |
| 5 | Plans + features + capacity + quota enforcement (no deploy) | feature denied off-plan; hard limit blocks; override allows; metering idempotent | AT-02/17 |
| 6 | EN/AM base + tenant editor (draft/publish/rollback) | A's override isolated from B; rollback restores; protected/unknown rejected; EN fallback | AT-23 |
| 7 | Subdomain routing, fail closed | tenant host→tenant; central host→platform; unknown→404 | AT-18 |
| 8 | Chapa simulator billing | verified success activates once; duplicate/forged/wrong-amount/pending never activate | AT-16/06 |
| 9 | Edge lease/enrolment contracts | schema + lease issuance on activation | EDGE-05 |
| 10 | README + .env.example + cPanel cron/public-root docs | present | §10 |

All items are implemented and covered by automated tests on MySQL/MariaDB
(31 tests, green). Planned commands: `composer install`, `php artisan migrate --seed`,
`php artisan test`, `vendor/bin/pint`, `npm run build`.

## 7. Key assumptions & decisions needing approval

Reversible assumptions taken to keep moving (flag to change):
1. Product name **Betanor Hospitality** (working name — trademark confirmation pending, SRS §12).
2. **Restaurant-first** sequencing (Phase 2) per SRS §11.
3. Seed tenants are fictional (Addis Grand Hotel; Lalibela Café).
4. Sample ETB plan prices/limits are configuration placeholders, not committed pricing.
5. Chapa via labelled simulator until real sandbox keys are provided.
6. `hotel.betanor.et` is treated as a tenant configuration host and seeded to the hotel tenant locally.

Decisions that **block later phases** and need the product owner (not blocking Phase 1):
- Confirmed Chapa merchant account, webhook secret, settlement/refund/recurring support.
- Ethiopian tax/fiscal and privacy/DPA requirements (qualified specialist).
- Hosting plan verification (PHP/DB/cron/TLS/backup limits) before any deploy.
- Edge appliance/OS, approved device/printer models, offline grace/lease duration.

## 8. Not in Phase 1 (by design)

Operational modules (PMS, POS, KDS, inventory, procurement, finance, CRM, events,
public CMS/booking, reports), the LAN edge runtime, full Livewire UI polish and
asset pipeline wiring, and any deployment. These are Phases 2–5 per SRS §11.
