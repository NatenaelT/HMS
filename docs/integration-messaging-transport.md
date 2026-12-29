# Integration spec — real email / SMS transport

**Status:** NOT wired. The consent gate, outbox, and a transport contract are
built; delivery runs through a labelled simulator. A real provider must be bound
explicitly with verified credentials. Do not simulate real sends.

## Existing seam

- Contract: `App\Domain\Messaging\Contracts\MessageTransport` (`deliver(OutboxMessage): bool`).
- Default binding: `App\Domain\Messaging\Transport\SimulatedTransport` (logs intent, never sends).
- Binding switch: `BetanorServiceProvider::register()` reads
  `config('betanor.messaging.driver')` (default `simulator`).
- Composer/queue: `NotificationService` records every message in `message_outbox`
  with its consent decision and status (`queued|sent|suppressed|failed`),
  idempotent on `(tenant_id, source_key)`. Marketing without consent is
  `suppressed` and never handed to a transport.

## What must be provided

- **Email:** an SMTP relay or an API provider (e.g. a transactional email API).
  Credentials in env only. A verified sending domain (SPF/DKIM/DMARC).
- **SMS:** a provider with Ethiopia (+251) reach; sender ID registration if
  required. Credentials in env only.
- The provider host(s) added to the environment network allowlist.

## Implementation steps

1. Add `EmailTransport` and `SmsTransport` implementing `MessageTransport`.
   Choose per `OutboxMessage->channel` via a small `ChannelRouter` transport, or
   bind a composite that dispatches by channel.
2. On success set `status=sent, sent_at=now()`; on provider error set
   `status=failed, reason=...` (the service already does this around `deliver`).
3. Make delivery asynchronous: dispatch a queued job per `queued` row so a slow
   provider never blocks the request; retry with backoff; respect the idempotency
   key so retries don't double-send.
4. Honour consent at send time (already enforced) AND suppression lists /
   unsubscribe for marketing. Add a per-tenant rate limit.
5. Config: `BETANOR_MESSAGING_DRIVER`, provider keys, default from-address /
   sender ID — all env only.

## Acceptance (CRM-03)

- A real service message is delivered and the outbox row is `sent`.
- A marketing message to a non-consenting guest stays `suppressed` and nothing
  leaves the system.
- Provider outage marks `failed` and retries without duplicating on the key.

## Rollback

Set `BETANOR_MESSAGING_DRIVER=simulator` — no real sends, no code change.
