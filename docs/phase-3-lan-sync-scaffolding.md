# Phase 3 — LAN / offline sync scaffolding (cloud side)

Spec reference: §47–51. This document records **what is implemented in this
codebase** and, explicitly, **what is not** — so nothing here is mistaken for a
working on-premise or hardware deployment.

## Implemented (cloud side)

- **Device registry** — `pos_devices` table + `App\Domain\Sync\Models\PosDevice`.
  Tenant-owned (`BelongsToTenant`, composite FK to `outlets`). Enrollment runs
  through `DeviceService::enroll()`, which requires the `pos` feature and
  consumes the `pos_devices` subscription meter (fail-closed capacity).
- **Signed, time-limited entitlement leases** — `DeviceService::issueLease()`
  returns an HMAC-signed payload (app key, kept in the environment) carrying the
  tenant, device, capabilities and expiry. `verifyLease()` checks the signature
  and expiry. Leases encode **capabilities only** — never payment-confirmation
  authority and never subscription-capacity expansion.
- **Idempotent event inbox** — `sync_events` table +
  `App\Domain\Sync\Services\EdgeSyncService::ingest()`. Idempotent on
  `(tenant_id, event_uid)`: a replayed event is recorded as `duplicate` and never
  reprocessed, so a WAN interruption and retry cannot double-apply a sale,
  payment or stock movement. Events without an id/type are quarantined.
- **Operator-visible sync states** (§49) — `online`, `local_connected`,
  `offline`, `synchronizing`, `sync_failed`, `action_required`, tracked on the
  device and updated via `DeviceService::updateSyncState()`.
- **Tenant console** — `Tenant\DeviceController` + `tenant/devices` view, gated
  on `restaurant.devices.manage`.

## NOT implemented here (separate, device-dependent effort)

- The **on-premise edge binary** that would run on a till/server inside the
  restaurant LAN, cache the menu, queue local events and flush them to the
  `ingest()` endpoint. This codebase provides the cloud-side contract it targets,
  not the binary itself.
- **Physical-hardware acceptance** (§64) — printers, cash drawers, KDS screens,
  card readers. None of this has been exercised against real devices.
- The **24-hour WAN-interruption endurance scenario** has not been run against a
  real edge; the lease TTL is configurable (default 1440 min) but the duration is
  not claimed as acceptance-tested.
- **Live payments** remain on the labelled Chapa simulator. An offline lease
  cannot confirm external payments.

## Downstream projection

`EdgeSyncService` records and dedupes the durable event log. Projecting accepted
events into domain tables (orders, payments, stock) is the responsibility of each
module's own idempotent handlers and is not part of this scaffolding.
