# Theming, branding & custom domains

This document covers the per-tenant theming system and the admin-managed custom
domain lifecycle added to Betanor Hospitality. It maps to the spec's config
engine (ADM-06 / §5) and the hostname registry (DOM-01..03).

## Design system

The whole app (management console, POS, front desk, KDS and the public guest
portal) is styled by one original design system:

- `public/css/betanor.css` — the design system. A **constant neutral scale**
  (surfaces, text, borders) keeps contrast WCAG-safe, while **brand colours** are
  CSS custom properties (`--brand-*`) injected per request.
- `public/js/betanor.js` — progressive enhancement only (collapsible sidebar,
  destructive-action confirms, toasts, live branding preview). The app works
  without JS.
- `resources/views/layouts/app.blade.php` — a responsive shell. Authenticated
  console pages get a collapsible sidebar + topbar; public/auth pages use a
  mobile-first plain layout (`@section('layout','plain')`).

Responsiveness: the sidebar collapses to an off-canvas drawer under 960px; form
controls grow to 46px touch targets and 16px text (no iOS zoom) on phones for
POS; public pages are mobile-first. EN/AM localization and the Noto Sans Ethiopic
font are preserved (`:lang(am)` line-height tuning included).

## Per-tenant theming & branding

Branding is **tenant-isolated** and resolved only for the tenant bound to the
request's trusted host — there is no cross-tenant leakage.

### What a tenant admin controls (`/branding`, permission `branding.manage`)

- A **preset theme** (Midnight, Emerald, Sand, Plum, Slate, Coral).
- **Primary** and **accent** colours (validated `#rrggbb` only).
- A **font** from a whitelist (never arbitrary remote CSS).
- A **logo** (https URL or a same-origin `/storage/...` path only; `javascript:`
  and `data:` URIs are rejected).

Changes are saved as a **draft** and previewed live (`?brand_preview=1`), then
**published**. Drafts and published versions are stored in the versioned config
engine (`settings_versions`, key `branding`) — publishing never needs a deploy,
and history/rollback come for free.

### What the platform admin controls (`/platform/tenants/{tenant}/branding`, `platform.tenants.manage`)

- **Allowed presets** — restrict which themes a tenant may choose.
- **Override & lock** — force a specific branding the tenant cannot change.

### Resolution precedence (highest first)

1. Platform override
2. Tenant published branding (config engine)
3. Legacy `tenants.brand` JSON (primary colour only)
4. Default preset (Midnight)

The chosen preset is always clamped to the tenant's allowed set.

## Admin-managed custom domains

A tenant can point **their own** domain (e.g. `www.theirhotel.com`) at their
site. Platform subdomains (`*.betanor.et`) and reserved central hosts cannot be
claimed as custom domains. Hosts are stored lowercase and validated.

### Lifecycle (DOM-02)

```
requested ─▶ dns_pending ─▶ tls_pending ─▶ active
     │            │              │
     └────────────┴──────────────┴──▶ failed ─▶ (retry dns) / retired
active ─▶ retired
```

Transitions are enforced server-side; illegal jumps (e.g. `requested → active`)
are rejected. A host is **only** routable when `active` **and** its tenant is
active — everything else **fails closed** (`HostResolver` throws → 404). The host
still only selects a destination; it is never authorization.

- Tenant admin: requests a domain and watches its status (`/domains`,
  permission `domains.manage`), with the exact DNS records to create.
- Platform admin: walks each domain through the lifecycle
  (`/platform/domains`, permission `platform.domains.manage`).

### Operator steps (real DNS/TLS is done out of band)

The app records state and shows instructions; it does **not** change real DNS.
For each requested domain the console shows two records the tenant must create at
their DNS provider:

| Type  | Name                                   | Value                               |
| ----- | -------------------------------------- | ----------------------------------- |
| TXT   | `_betanor-challenge.<host>`            | `betanor-verify=<verification_token>` |
| CNAME | `<host>`                               | `edge.<root_domain>`                |

(For an apex/root domain that cannot use CNAME, point an A record at the edge IP
instead.)

Platform operator workflow:

1. Tenant creates the TXT + CNAME records and the request appears in
   `/platform/domains` as **Requested**.
2. Operator confirms the TXT record resolves, then advances to **DNS pending →
   TLS pending** ("DNS verified → issue TLS").
3. Operator (or the edge's ACME client) issues the TLS certificate for the host,
   then advances to **Active** ("TLS issued → activate"). The host now routes to
   the tenant.
4. If any check fails, mark **Failed** (with a reason) — the tenant sees it and
   can fix DNS; the domain can be retried from `dns_pending` or retired.

Nothing routes to a tenant until the operator has verified control and TLS, so an
unverified or spoofed host can never reach tenant data.
