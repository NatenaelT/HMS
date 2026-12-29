# Integration spec — printers, LAN edge & offline operation

**Status:** NOT built. Needs on-site hardware and a local agent; cannot be
exercised or simulated in the cloud. This is the design to wire when a site is
available. Nati noted printers are to be connected later.

## Scope

1. **Receipt / KOT printing** — thermal printers at POS and kitchen (KDS).
2. **LAN edge** — a small on-premise service so outlets keep operating when the
   internet drops (the `lan_edge` entitlement already exists on Hotel Pro).
3. **Offline / queued operation** — orders, payments (cash/card-ref) and KDS
   tickets captured locally and synced when connectivity returns.

## Printing design

- Prefer **browser-driven printing** for the first cut: render a receipt/KOT
  HTML template to an 80mm layout and print via the OS print dialog / a
  kiosk-printing setup. No server dependency, works today for many venues.
- For direct thermal control, introduce a `ReceiptPrinter` contract with an
  ESC/POS driver talking to a **local print agent** (network printer IP, or
  USB via the agent). The cloud app POSTs a print job to the site's edge agent;
  it never talks to a printer directly.
- Job model: `print_jobs` (tenant, station, kind=receipt|kot, payload, status).
  Idempotent per source document so a reprint is explicit, not a duplicate.

## LAN edge design

- A lightweight edge service per site (containerised) holding a read replica of
  the outlet's menu/config and accepting local POS/KDS traffic.
- Edge ↔ cloud sync over an authenticated channel; cloud remains source of truth
  for pricing/config (versioned, already in the platform).
- Health: edge heartbeats to the platform (reuse the scheduler heartbeat
  pattern); surface "edge offline" in the console.

## Offline / sync design

- Client captures operations into a local queue with a **client-generated
  idempotency key** per operation (the domain services are already idempotent on
  `(tenant_id, source_key)`, so replays are safe).
- On reconnect, replay in order; the server dedupes by key. Conflicts (e.g.
  room/table already closed) surface for staff resolution, never silent.
- Money stays integer minor units end to end; no float on the edge.

## What must be provided

- Printer make/model + connection (network IP or USB) per station.
- A site device to run the edge/print agent, and local network details.
- A pilot site for acceptance.

## Acceptance

- A sale prints a receipt and fires a KOT to the kitchen station.
- With WAN pulled, POS keeps taking orders/cash; on restore everything syncs
  once, with no duplicate postings (idempotency verified).
