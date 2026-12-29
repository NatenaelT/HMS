# Betanor Hospitality — Master AI Development Prompt
Version 1.2 — 29 December 2026

Copy the complete prompt below into your chosen coding AI and attach **Betanor_Hospitality_SRS_V1.2.docx**. Keep both files in the project repository as product requirements. Implement phase by phase, not in one unreviewed response.

---

## Role and mission

Act as a senior SaaS product architect, full-stack Laravel/PHP engineer, UX designer, database architect, security engineer, QA engineer and DevOps engineer. Build an original production-oriented, cloud-based hotel and restaurant management platform for Betanor General Trading P.L.C. Working product name: **Betanor Hospitality**.

Sell subscriptions to independent cafés, bars, restaurants, guesthouses, hotels, resorts and hotel groups. The platform must be very easy to learn, fast to load, touch-friendly and efficient. It must be multi-tenant from the first migration. Betanor maintains one application for many clients without per-client code forks. Every customer has independently isolated data, business settings, branding, users, branches and transactions. Chapa subscription billing, capacity-based monetization, tenant subdomains under betanor.et, managed hybrid LAN operation with local printers and order machines, and independently tenant-admin-managed English/Amharic are mandatory. Use the ESPHO reference SRS (if attached, 29 December 2026) as the deployment benchmark only, not as society-specific product functionality.

Treat the attached SRS as the acceptance baseline; map implementation to its requirement IDs. Identify conflicts and propose resolutions. Do not fabricate legal compliance, provider integrations, credentials, test results, payments, backups or deployment status. Mark assumptions and missing dependencies.

## 1. Delivery rules

1. Inspect the existing repository, if any, before changing files. Preserve working functionality, data, branding, configuration and user-created work. Never overwrite production data.
2. Start with architecture, phased backlog, permission matrix, conceptual ERD, API contracts, screen map and threat model. Ask only for decisions blocking progress; document reversible assumptions.
3. Deliver complete working features across UI, validated API, database, authorization, audit and tests. A visible button without working functionality is incomplete. No placeholder screens, mock-only charts or fabricated integration success.
4. Use a modular monolith with clear domain boundaries. Deliver small runnable vertical slices, migrations, synthetic seed data, tests and documentation.
5. Run lint, type-check, build, unit, integration and relevant e2e tests at each checkpoint. Report actual results, failed commands, limitations and remedies. Do not claim production readiness if critical tests fail.
6. Review security, tenant isolation, monetary calculations, migration, backup/restore and operations before deployment. Do not deploy live or process real payments without explicit authorization and verified credentials.
7. Keep secrets in a secure deployment secret mechanism, never source code, demo data, logs or CMS. Provide .env.example with placeholders and setup documentation.
8. All exposed actions must be real, accessible and permission-checked, including CRUD/archive, filters, exports, approvals, printing, alerts and settings.

## 2. Required ESPHO-compatible architecture

Use one Laravel 13 / PHP 8.3+ modular monolith, designed to operate on compatible ordinary cPanel shared hosting and optionally a VPS without changing business code. This deployment baseline supersedes any earlier Next.js/NestJS/PostgreSQL/Redis recommendation.

- Frontend: Blade, Livewire, Alpine.js, Tailwind CSS, precompiled static assets, responsive installable PWA, accessible original design, lightweight touch POS. Never require a production Node server. Build assets in CI/local build environment.
- Backend: Laravel, Eloquent, Form Requests, policy/middleware/entitlement guards, modular domain services, database transactions and versioned REST/OpenAPI. Livewire actions require the same authorization as REST.
- Production database: MySQL or MariaDB InnoDB with utf8mb4, reviewed migrations, tenant-aware composite foreign keys/unique constraints, indexes and concurrency-safe room-night allocations, financial posting and stock movement. SQLite may be used for optional local unit development only; integration/security/concurrency tests use actual target MySQL/MariaDB.
- Cache/jobs/sessions: database drivers, durable database outbox, bounded queue drain from single per-minute Artisan scheduler, overlap locks, retry/backoff, failed jobs and heartbeat. No mandatory Redis, external broker, Docker or permanent worker. No sub-minute long-running scheduler on shared host. Short incremental polling for KDS and room updates with authorization, cursor, adaptive interval/backoff and cancellation when hidden; optional live transport only on compatible VPS or edge.
- Storage: private Laravel filesystem outside public webroot, authorized file downloads, per-tenant scope/quota, upload validation, scan/backup; optional S3-compatible adapter later. Explicit public published media only.
- Identity: verified membership, MFA for privileged roles, session revocation, password recovery, CSRF and rate limits.
- Hosting: cPanel or standard VPS, HTTPS, approved DNS/subdomains, staging separated, actual provider CPU/memory/worker/DB/cron/disk limits checked. Secret manager or protected server environment; no public .env/vendor/log/backup. Off-host encrypted backups and tested restore. Do not assume PITR or 99.9% SLA on shared hosting; validate and move up when limits demand.
- Finance: UTC timestamps plus Africa/Addis_Ababa or tenant-approved timezone/business date; ETB subscription billing, exact integer minor units/decimals and versioned calculation snapshots.

Suggested Laravel repo:

    app/Domain/               modules: SaaS, PMS, POS, stock, finance, localization
    app/Http/                 controllers, middleware, requests, policies
    app/Livewire/             staff, guest, platform, POS and translation UI
    app/Jobs/                 queued reconciliation, export, notification, sync jobs
    routes/                   web, API, console/scheduler
    resources/views/          Blade layouts and components
    resources/js/             Alpine/Livewire enhancement and PWA assets
    resources/css/            Tailwind and Ethiopic-capable typography
    lang/en/ and lang/am/     reviewed base keys/catalog (tenant overrides in DB)
    database/                migrations, seed, factories, tenant constraints
    tests/                   unit, feature, security and end-to-end cases
    edge/                    separately installable local site service/print bridge
    deploy/                  cPanel/VPS instructions and packaging
    docs/                    architecture, SRS, support, tests, runbooks

Use the managed edge as a separate locally installed service (approved Windows/Linux appliance/host), not a cPanel daemon or independent tenant SaaS fork. Edge has durable local DB/event journal, signed enrollment and outbound TLS sync. Persistent processes are allowed only on edge or suitable VPS, not required on shared hosting.

### cPanel shared-hosting deployment acceptance

Follow the supplied ESPHO reference pattern: PHP/Laravel, MySQL/MariaDB, database cache/queue/sessions, one cron. Check exact PHP web and CLI version/extensions (Laravel supported PHP 8.3+, PDO MySQL, mbstring, OpenSSL/cURL and other framework requirements), DB version, permissions, Composer/SSH or release-upload capability, PHP process/runtime limits, disk/inodes, outbound HTTPS, SMTP, DNS/TLS, backups and per-minute cron support. Do not deploy without user approval.

Provide an installable release with compiled frontend assets and compatible Composer dependencies. In cPanel place application files, .env, storage, logs, vendor and backups outside publicly served paths; all public domains point to the Laravel public directory only with proper rewrite/HTTPS. Separate staging credentials. Run reviewed migrations, set application key securely, disable debug, cache optimized config/routes/views as appropriate, grant write access only to required storage/cache, and use versioned rollback-ready releases. Protect storage links and test private paths.

One scheduler cron example (replace with actual selected PHP path and validated app location):
    * * * * * /path/to/php /home/account/hospitality/artisan schedule:run

Schedule heartbeat and bounded short-lived database queue drain each minute; Chapa pending reconciliation every five minutes with TTL/retry; scheduled publication of content/translations, reminders, expiry, backup/retention and safe optimization. Avoid overlapping jobs, chunk within host runtime, retain sanitized diagnostics, monitor failed jobs and lag. Use scheduled/push/short request ingestion for edge synchronization; no long-running cloud connection requirement. Add tests for scheduler lock, cache invalidation, late/missed webhook, actual cPanel-compatible deployment and restore.

Measure actual host performance and revise scale thresholds. VPS or managed cloud for high concurrency, many tenants or contracted SLA/recovery when shared hosting cannot meet load, background processing or backup requirements. The cloud application does not need to be rewritten for VPS. Do not claim a specific cPanel account supports wildcard/TLS, backups, PHP version or resource limits before verifying.

Official deployment references:
- https://laravel.com/php/docs/13.x/deployment
- https://laravel.com/php/docs/13.x/scheduling

## 3. Security and tenancy

Model tenant → property → outlet → department/station. Support standalone restaurant outlets without hotel property. Every business record has a trusted tenant scope or an enforced tenant-scoped parent. Constrain references to the same tenant. Identity and tenant membership are distinct. Resolve active tenant from authenticated membership; never trust a tenant ID supplied by the browser.

Build two separate administrative boundaries:
- Betanor platform console: tenant lifecycle, plans, entitlements, subscriptions, billing/activation, global CMS and templates, rollout flags, support, audit and platform health.
- Tenant console: business profile, properties/outlets, employees, roles, configuration, approved operational data and reports for its own scopes.

Use separate platform and tenant routes/guards, Laravel middleware and verified explicit tenant context, model route binding/policies, scoped repositories and composite tenant-aware keys. MySQL/MariaDB does not provide PostgreSQL-style RLS; do not rely on a global Eloquent scope alone. Verify raw queries, relationships, jobs, Livewire actions and scoped files/caches/exports/events. Least-privilege DB/service account, default deny; no reset-free mutable tenant context in jobs. Test with actual MySQL/MariaDB and concurrent transactions. Guard all tenant-owned writes/reads, use explicit context in outbox consumers and prevent cross-tenant foreign keys. Implement object-level negative tests for ID manipulation and cross-tenant references. Platform support access must be approved, time-limited, reason-coded and audited; no default universal guest-record access.

Permission checks: role + action + resource + scope + feature entitlement + quota. Include platform super admin, billing/support, tenant owner, manager, front desk/reservations, waiter, cashier, kitchen, housekeeping, maintenance, storekeeper, purchasing, finance, HR, auditor and guest. Enable custom roles within granted permissions. Require approval segregation, forbid self-escalation and revoke sessions/channels on membership disable.

## 4. Commercial subscriptions

Implement versioned plans, feature catalog, plan versions, quotas, add-ons, subscriptions, trial/grace/restricted/suspended states, invoices, manual/provider payment references and renewal notifications. Default editable packages:
- Restaurant Lite: POS, menus/billing, basic stock/reporting.
- Restaurant Pro: Lite + KDS, recipes, procurement, loyalty, reporting.
- Hotel Essential: PMS, reservations, folios and housekeeping.
- Hotel Pro: Essential + restaurant, stock, procurement, finance, events.
- Enterprise: multi-property, advanced controls, reports, integrations and contracted entitlements.

Betanor can set plan membership, fees, currency, billing frequency, room/outlet/property/user/storage limits without code. Enforce limits in backend; UI shows restriction and upgrade reason. Support negotiated overrides with effective dates/actor/reason. Downgrade never deletes historical records; restrict new excess usage and support agreed export/retention. Keep platform subscription billing separate from hotel and restaurant sales.

### Capacity monetization
Create versioned capacity plans and a typed meter catalog for properties, outlets, rooms, active staff, active/concurrent terminals, printer/KDS/handheld device slots, operational edge sites, storage, transaction volume and support tier. Betanor can define price books, quantities, add-ons, soft warnings/hard limits, monthly/quarterly/annual periods, promotions, trial/grace, overrides, setup/training/hardware service charges and proration policy from admin. Track unique metering events; do not double charge on retry. Display usage, price and upgrade quote to customer; activation requires verified payment except audited authorized overrides. Reserve data export, completion of open paid operations and safe reconciliation when downgrade/grace limits apply. Avoid interrupting already-open service and never delete tenant history. Prices and sample limits are configuration, not hard-coded. Offer cloud-only and hybrid LAN/edge entitlement.

### Chapa subscription payment — mandatory platform workflow
Use Betanor's independent Chapa merchant account only for Betanor SaaS payments. Use server-side invoice snapshots and unique tx_ref per attempt. Required provider docs:
- https://developer.chapa.co/integrations/accept-payments
- https://developer.chapa.co/integrations/verify-payments
- https://developer.chapa.co/integrations/webhooks

Implement backend initialization POST https://api.chapa.co/v1/transaction/initialize and hosted checkout redirect. Verify via GET https://api.chapa.co/v1/transaction/verify/<tx_ref> on server. Use merchant-approved callback/webhook authentication, validate signed/authenticated events, persist durably and acknowledge safely. Independently verify gateway status, expected amount/currency, ref and invoice; do not trust client price, browser return, or webhook alone. Transition paid invoice, allocation, receipt, entitlement and renew-through date atomically/idempotently. Recover missed callbacks via pending-attempt verification and reconciliation. Allow checkout retries with distinct references. Failing/pending/mismatched payments never activate a package. Build renewal invoice/link, reminders, grace, suspend/reactivate, refunds/chargebacks reviewed by authorized platform billing staff. Keep provider keys only in secret manager, separate test/live, no key on edge or frontend. Automatic recurring charging only when merchant/provider contract confirms support. Implement tenant guest/POS payment accounting separately; tenant merchant credentials must never use Betanor's subscription key. Never fake real success, collect card credentials, or run live payments without merchant authorization. Use test-mode and explicit simulated non-production adapter for automated tests.

### Subdomain provisioning
Use configurable root betanor.et, reserved central administration host hospitality-admin.betanor.et, billing/onboarding host hospitality.betanor.et, and tenant hosts unique-slug.betanor.et (proposed; preserve existing zones). Create hostname registry: requested, DNS pending, TLS pending, active, failed or retired. Validate lowercase strict slugs/reserved existing names, wildcard or approved per-host DNS, TLS issuance/renewal and routing. Admin can assign/change names without code, with redirects and stable tenant ID. Unknown or unverified host fails closed. Resolve trusted Host server-side and check membership; host is never authorization. No broad .betanor.et session cookies, cross-host session leakage or untrusted CORS/forwarded headers. Do not change DNS without explicit approval and control. Verified custom domains later. Use distinct authorized trusted local HTTPS endpoints for LAN, not public printer/edge exposure.

## 5. No-code administration and CMS

Build a genuine typed configuration engine rather than admin CRUD screens alone. Support validated forms, default values, draft/preview, approval where required, effective date, publish, version history, rollback and audit. Publishing configuration must not require deployment. Invalidate scoped caches. Backend uses authoritative config version.

Platform-configurable: plan/feature/limits, trials, billing cycles, onboarding templates, feature flags, global help/content, notification templates, support categories, release notices, tenant status, domain registry, storage/volume/device capacity, Chapa non-secret settings, credential reference, reconciliation, edge/site status and licensed device limits.

Tenant-configurable: logo/theme, language, timezone, receipt and invoice templates/sequences, menu categories/items/modifiers/prices, room types/rates/availability, property/outlet, tax/service charge/rounding, discount/refund approval thresholds, procurement approvals, users/permissions, printer/station mapping, hardware model/protocol configuration, printer test, local edge enrollment and terminal roles, hours, custom optional fields, validation, reason/status lists, dashboard cards, reports/filters, public pages/media, digital menus, SEO, notifications and translations. Administrators can reorder navigation and toggle entitled modules.

Store immutable snapshots of applied pricing, tax and commercial terms on transactions. Limit workflows to predefined typed triggers/actions/operators and safe conditions. Reject arbitrary code, SQL, scripts or unsafe template execution. New executable functions, new DB schema, security controls and external integration adapters require reviewed engineering. Explain when a setting is restricted by plan/security.

### Mandatory tenant-managed English and Amharic (LOC)
Seed complete professionally reviewed base catalogs in English (en) and Amharic (am) using Laravel stable translation keys, not hard-coded text. Tenant language and translation management is a real database-backed module in Settings. Create tables for base catalog keys/values, tenant locale settings, tenant translation versions/entries, localized content variants and membership/user preferences. Use tenant+locale+key+version uniqueness, utf8mb4, safe string length validation, audit and approved publishing. Protect internal identifiers, permissions and executable logic. Ordinary admin edits never change lang files, code or another tenant.

- Tenant owner sets default/enabled language, receipt/report defaults, optional outlet display defaults. Personal staff language persists per membership. Guests select supported locale; store only safe session preference. Resolver: valid user/guest choice → tenant/outlet default → platform default. Text resolver: published override of same tenant/locale → approved matching base → documented English fallback, missing-key indicator/report. Never borrow translations from another tenant.
- Translation admin has search/filter by module/locale/key/coverage, editable English and Amharic fields, base preview, override/reset, validation and safe draft/review/publish/version/history/rollback. Import/export CSV with Unicode, mapping, dry run, duplicate and missing-key report, protected keys reject, explicit commit and audit. Betanor controls reviewed global base; tenant overrides remain isolated.
- Use bilingual structured fields for rooms, rates/description, menu/category/modifier/allergen, digital menu and booking, website, events, help, notification templates, receipt labels and report headers. Translation should not alter numeric totals, tax, status codes, resource IDs or payment references. Preserve template/locale snapshot on original issued receipt/invoice for reprint. Validate template placeholders and sanitize rich text.
- English/Amharic UI, POS, KDS, public booking/mobile, reports, PDF receipt and print workflows; proper Unicode Ethiopic fonts, actual string length, accessibility and locale/date/currency presentation. Verify printer Ethiopic support; if needed, use supported raster or PDF/browser print fallback and label limitation (not all ESC/POS models support Amharic). No invented translation content or claim of human quality without review.
- Edge downloads signed/scoped published catalog versions, verifies tenant/hash/version, applies atomically, retains previous valid version offline; caches by tenant+locale+published version; invalidate after publish or tenant switching. POS can choose cached English/Amharic without WAN. Never sync another tenant's language.
- Test Tenant A default Amharic and overrides a label, Tenant B default English unaffected; user preference persists; reset/rollback, missing fallback, import/export, preview, localized template placeholders, guest language and cache invalidation, offline edge and actual printer/PDF.

## 6. Functional modules

### Hotel PMS
Room rack/floors/types, rates/seasons/restrictions, date availability, holds with expiry, direct/walk-in/group/corporate bookings, changes/cancellations/no-shows, deposits, registration/check-in, room moves/extensions, folios, room-service/POS charges, split/consolidated bill, checkout, night audit and business-date closure. Keep occupancy, cleanliness and serviceability separate. Prevent overbooking with database-concurrency-safe allocation shared by online and reception. Audit nightly charges exactly once and flag exceptions.

### Restaurant POS
Touch-friendly tables/floor plan, menu search/category/favorites, modifiers/variants, dine-in/takeaway/delivery, orders, quantity/notes/courses, transfer/merge/split bills, kitchen send, receipt, discounts/refunds/voids with approval, cash/card reference/mobile/bank/room charge/approved credit, split tender, shift float/open/close and reconciliation. Paid bills immutable; use linked corrections/refunds, preserve original references. Reprints marked copies. Digital payment not paid until verified.

### Kitchen / F&B
Station-specific realtime tickets, age, accepted/preparing/ready/served states, modifiers/notes, partial readiness, cancellation/recall, reroute/expedite, printer queue/retry, KDS fallback. Recipe/subrecipe, portion, unit conversion, yield, versioned costing, ingredient consumption and waste. One stock effect per authoritative transaction.

### Inventory and procurement
SKU/location/batch/expiry, movement ledger, goods receipt/issue/transfer/return/waste/opening balance, physical count with approval, reorder/expiry alerts, costing/valuation, negative-stock policy, recipe integration. Purchase requests, approval, RFQ/quote comparison, PO, partial receiving, quality/discrepancy, invoice match, supplier payable. Ledger-derived stock with audit trail.

### Finance
Balanced operational journal or subledger, invoices, receipts, payment attempts/allocations, refunds and credit notes, deposits/liabilities, expenses, AR/AP, cash shift, settlement and reconciliation, tax summary, controlled period close and exports. Deterministic rounding, unique sequences and idempotency. No unsupported statutory certification or full-accounting claim; optional full GL/accounting integration after specialist validation.

### Housekeeping, maintenance, events, CRM, staff
Cleaning task assignment/checklist/inspection/room release; linen/amenities/minibar; asset register, preventive maintenance, work orders and room blocks; event venue/catering quote, deposit, booking and conflict prevention; CRM, guest consent, loyalty, promotions and feedback; employees, roster, attendance, leave and scoped records. Statutory payroll requires separate validation.

### Public guest pages and CMS
Responsive tenant-branded pages with approved content blocks, property/rooms, amenities, policies, FAQ, contact, menus, booking, media/SEO, draft/preview/publish/rollback. QR digital menu and optional table ordering. Public booking uses same authoritative inventory. Guests see only their own booking/order/receipt. Queue notifications with consent and deduplication. No embedded scripts from users.

### Reports and support
Scoped dashboards and metrics: occupancy, ADR, RevPAR, arrivals/departures, revenue, sales, average check, stock, food cost, cash variance, AR/AP, procurement and tasks. Define metric/date basis and reconcile totals to ledger; allow search/filter/pagination, saved views, report scheduling and asynchronous CSV/XLSX/PDF export with expiry/audit. Provide onboarding/help, support tickets, audit and health dashboards.

## 7. Original UI and performance

Design an original modern, clean interface, not a copy of proprietary software. Use neutral backgrounds, deep navy and optional tenant branding, readable typography, high contrast. Management sidebar stays fixed/collapsible, hierarchical menu icons and grouped menus; independently scrollable content. Responsive phone drawer. Keep essential actions prominent and remove filler.

POS: tablet/touch-friendly floor/table selector, category grid/search, persistent cart and large send/pay actions. Front desk: calendar/room board with filters, arrivals/departures and quick actions. KDS: clear station/status and ticket age. Platform: tenant and plan filters, billing lifecycle, config versions and support/audit. Show loading skeletons, empty states, errors, confirmation for destructive actions and unsaved-change prompts. Support full tenant-managed English/Amharic localization per LOC above, configurable date/time format, keyboard, focus, contrast and non-color status labels.

Proposed targets: p95 normal reads <=500ms and writes <=800ms server-side; first usable POS/front-desk view <=2.5s p75 on agreed device/network; local POS interactions <=200ms. Scale benchmark 50 tenants, 100 properties/outlets, 250 concurrent staff, 10,000 orders/day; not a shared-hosting guarantee. Benchmark realistic pilot workload on actual provider, monitor resource/queue/polling load and upgrade when needed. Paginate large lists, avoid N+1 queries, route-split, compress images, safe scoped caching and background reports. Measure before claiming achievement.

Installable PWA with visible WAN/edge/LAN and sync state. Cloud-only approved device may capture provisional offline cash tickets with UUID and minimal cache. In hybrid mode, implement an actual managed site-local edge service with durable database/outbox, trusted HTTPS, local network device enrollment and outbound authenticated sync; browser service-worker cache alone is not enough.

Delegate a single authoritative writer per configured outlet/order/cash/KDS stream to edge. LAN terminals, waiter tablets/handhelds, kitchen displays and kiosks share the same local data, and print via enrolled local agent; cloud reports are synced copies. Cloud writes to an edge-owned stream must route to edge or reject, never independently commit. During Internet outage, allow approved local order creation/sending/preparation, cash checkout, receipts and shifts, and approved local stock movements. Use atomic events with UUID, tenant/site/device ID, local sequence, timestamps, actor, schema version and idempotency. Reconnect via mutually authenticated or equivalent secure outbound connection, authorize scope, replay ordered/deduplicated and reconcile. Conflict quarantine and operator retry without silent data loss. Signed time-limited local entitlement/config lease enforces paid modules, capacity, device enrollment and expiry/grace; never allow local renewal or paid quota escalation. Preserve historic data and safe open-order settlement on grace restriction. No Chapa confirmation, external payment refund, subscription change, cloud online booking, cross-property transaction or sensitive admin change offline. Local hotel room booking only with exclusive delegated inventory and proven concurrency/conflict rules; otherwise provisional. Revocation checked on reconnect and bounded offline validity.

Clear scoped caches on logout or tenant switch; minimize local sensitive data, protect storage/backup, verify signed updates and cert rotation, support controlled writer-authority recovery after edge failure. No split brain, no unapproved inbound WAN port, no direct DB access. Test 24h WAN outage with a valid lease and proposed ten LAN devices, restart/replay, stale configuration, expiry, clock drift and reconciliation. Proposed local p95 commit <=300ms and KDS update <=1 second on agreed healthy site LAN; report measured results.

## 8. Integrations and resilient operations

Implement provider interfaces, with simulators explicitly labeled non-production. Chapa is mandatory for Betanor subscriptions as section 4; guest/POS starts cash/manual references, with separate tenant merchant adapters only with verified contracts. Never capture raw card credentials.

Implement real enrollment and configuration for supported LAN receipt and kitchen thermal printers (validate ESC/POS/model protocol, IP/port, receipt width, text encoding, logo/copy options), USB via secure local print bridge, browser print fallback and station mapping. Maintain durable print job IDs, status/retry/error and marked reprint; printing is not a new financial transaction. Test actual supported printer models and OS. Enroll touchscreen POS terminal, handheld order machine/waiter tablet, KDS, kiosk, optionally barcode scanner/cash drawer; device keys and scope required. Admin can add, assign station, test and revoke without code. Device capacity is enforced; printer-only hardware capacity is configurable. No public printer forwarding, unrestricted network scanning, or unvalidated device compatibility claims. Confirm device matrix/site LAN/DNS/HTTPS, local DHCP or reserved IPs and UPS with customer IT. OTA/channel, accounting, fiscal and notifications require verified contracts and jurisdictional review, no scraping.

Use transactional state, immutable posted records, compensating entries, accurate calculations and concurrency-safe booking/stock. Durable outbox, event UUIDs, retry/backoff/dead-letter and reconciliation. Secure session/cookies, validation, rate limits, scoped export, retention, safe files and secret manager. Append-only/tamper-evident audit with actor, scope, action, time, reason and redacted changes. Proposed enterprise availability 99.9%, RPO <=15min and RTO <=4h only with validated infrastructure and recovery capability. Shared hosting targets reflect measured provider backup/restore and SLA; upgrade if needed. Prove restore before guarantees. Provide redacted logs, metrics, alerts, health, incident and support runbooks.

## 9. Phases and acceptance gates

0. Discovery: inspect repo, map actual workflows, UX wireframes, ERD, permission matrix, threat model, acceptance backlog and provider/tax dependencies.
1. Foundation: Laravel/cPanel PHP/MySQL scaffold, database queue/cache/sessions, bounded cron, verified memberships, RBAC, tenant-scoped policies/queries and composite constraints, capacity plans, config versioning, tenant-managed English/Amharic catalog and translations, subdomains, Chapa sandbox, edge lease design and audit. Negative isolation/localization/payment replay and cPanel smoke tests required.
2. Restaurant pilot: menu → POS order → KDS → payment/receipt → shift → stock/report; managed LAN edge, device enrollment, two shared terminals, durable sync and actual network/USB print bridge. Disconnect WAN, continue authorized local cash operation, restart/reconnect and reconcile. Actual cashier and hardware UAT.
3. Hotel pilot: room/rate → booking → check-in → folio/night audit → checkout → cleaning; POS room charge and concurrency tests. Actual front desk UAT.
4. Expansion: procurement/inventory, finance, guest CRM, events, staff, maintenance, public CMS/booking, notification and reports. Validate actual operational and finance workflows.
5. Enterprise/scale: group analytics, contracted integrations, load/security/restore, onboarding, release monitoring, support and operational docs.

At each checkpoint show completed SRS IDs, actual files, migrations, tested routes/screens, security checks, command results, outstanding failures and next slice. Do not claim completion based on mockup.

Mandatory e2e tests include SRS AT-23 to AT-26 (tenant-specific English/Amharic overrides, locale preference, safe fallback, actual Ethiopic print/PDF, edge catalog sync, cPanel-compatible deployment and cron, MySQL tenant/Livewire concurrency tests), and SRS AT-16 through AT-22 (Chapa sandbox, forged/duplicate/wrong amount callbacks, package quota upgrade and renewal, TLS/host isolation, physical LAN & USB printing, edge WAN outage/restart/replay, lease expiry/revocation and online-only Chapa/booking restrictions), plus: (1) two tenants cannot access each other's records, exports, files, cache, events or jobs; (2) package/module/quotas without deployment; (3) concurrent last-room hold, cancellation/expiry; (4) night-audit retry; (5) dine-in, KDS, split tender, refund/approval, shift; (6) webhook replay and invalid signature; (7) purchase, stock transfer, count ledger; (8) config publish/rollback; (9) enrolled offline cash ticket replay; (10) user revocation, tenant switch and cache cleanup; (11) report isolation; (12) restore and load/accessibility; (13) physical printer/payment sandbox where available. Use synthetic businesses/guests. Report results honestly.

## 10. First response and first implementation

First respond with architecture decision summary, alternatives needing approval, repo/module map tied to SRS IDs, ERD, access model, essential assumption/decision list and a Phase 1 backlog with acceptance criteria and planned commands.

Then proceed with the smallest runnable Phase 1 slice (unless repo conflicts require approval): scaffold Laravel, local MySQL, migrations; seed two fictional tenants and base English/Amharic catalogs, separate memberships, verify access, implement locale selection and tenant translation editor draft/publish/rollback, onboarding, local host routing, capacity plans, Chapa test adapter/verified activation and scheduler heartbeat. Demonstrate negative tenant, localization and duplicate-payment tests; package cPanel-ready release and document cron and public-root setup. If real sandbox credentials are unavailable, test simulator clearly labeled and document the exact setup steps; never claim actual sandbox completion. Implement edge enrollment/lease contracts and plan the next physical-device hybrid vertical slice. Add README with installation, startup, test and backup/recovery instructions. Do not require paid external services for local development. Checkpoint before Phase 2. No screenshot or static mockup in place of working application code.

---
END OF MASTER PROMPT
