# Integration spec — Chapa live payments

**Status:** NOT wired. The code seam exists and runs against a labelled
simulator by default. Going live requires verified merchant credentials and
Nati's explicit authorization. Do not claim sandbox/live success without real
keys and a real transaction.

## Existing seam (already in the codebase)

- Contract: `App\Domain\Billing\Contracts\PaymentGateway`
  (`initialize`, `verify`, `verifySignature`, `isSimulated`).
- Default binding: `ChapaSimulatorGateway` (non-production, never real money).
- Dormant real adapter: `App\Domain\Billing\Gateways\ChapaHttpGateway`
  (`POST {base}/v1/transaction/initialize`, `GET {base}/v1/transaction/verify/{tx_ref}`).
- Binding switch: `BetanorServiceProvider::register()` reads
  `config('betanor.chapa.driver')` → `simulator` (default) vs `live`/`test`.
- Config (env only): `CHAPA_DRIVER`, `CHAPA_BASE_URL` (default `https://api.chapa.co`),
  `CHAPA_SECRET_KEY`, `CHAPA_WEBHOOK_SECRET`.
- Network: `api.chapa.co`, `chapa.co`, `dashboard.chapa.co` are already on the
  environment allowlist.

## What must be provided (by Nati / the merchant)

1. A verified Chapa merchant account.
2. Live secret key (`CHAPA_SECRET_KEY`) and webhook secret (`CHAPA_WEBHOOK_SECRET`),
   set in the environment only — never in source, logs, or the frontend.
3. Written authorization to process real money.

## Go-live steps

1. Set `CHAPA_DRIVER=live` and the two secrets in the environment.
2. Register the webhook URL in the Chapa dashboard → the app's callback route
   (`callbackUrl` passed to `initialize`). Confirm the signature header name and
   algorithm against current Chapa docs and make sure `verifySignature` matches
   before enabling.
3. Idempotency: persist `tx_ref` per `PaymentAttempt`; on webhook AND on
   `return`, call `verify($txRef)` server-side and treat the provider's verified
   status as the source of truth (never the browser redirect alone).
4. Reconciliation: a scheduled `verify` sweep for attempts left `pending` past N
   minutes (dropped webhooks). Log every state transition to the audit trail.
5. Refunds: confirm Chapa's current refund capability; until supported in-API,
   record manual refunds against the invoice and reconcile.

## Acceptance (BIL-02/03/04)

- A real small-value transaction initializes, redirects, pays, and the webhook +
  server verify both mark the invoice paid exactly once (idempotent).
- A tampered/invalid signature is rejected.
- Secrets never appear in source, logs, or responses.

## Rollback

Set `CHAPA_DRIVER=simulator` (or clear the secret) — the provider falls back to
the simulator with no code change. Any in-flight live attempts must be
reconciled first.
