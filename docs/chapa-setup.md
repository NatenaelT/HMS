# Chapa integration — setup and the Phase 1 simulator

Betanor's own Chapa merchant account is used **only** for Betanor SaaS
subscription payments (never tenant guest/POS revenue). Keys live in the
environment / secret manager — never in source, logs, the frontend, or the edge.

## Phase 1: labelled simulator (default)

`CHAPA_DRIVER=simulator` selects `ChapaSimulatorGateway`. It is a
**non-production** stand-in that **never contacts Chapa and never moves money**.
It exists so the full workflow — initialize → webhook signature → server verify
→ activation, plus duplicate/forged/wrong-amount/pending handling — can be
exercised locally and in CI without live credentials.

- Hosted checkout is replaced by a local screen at `/_sim/chapa/checkout`
  (disabled in production).
- Pressing "Simulate successful payment" posts a correctly **HMAC-signed**
  webhook to the real pipeline (`/api/billing/chapa/webhook`).
- Webhook signature uses `CHAPA_WEBHOOK_SECRET`, or a fixed local-only secret
  when unset.

We do **not** claim any real sandbox success in Phase 1.

## Enabling the real Chapa sandbox (later, requires authorisation)

Do this only once a Chapa merchant account and credentials are confirmed and the
work is explicitly authorised:

1. Obtain **test** keys from the Chapa dashboard (secret key + webhook secret).
2. Set in the environment (not source):
   ```
   CHAPA_DRIVER=test
   CHAPA_SECRET_KEY=CHASECK_TEST-xxxxxxxx
   CHAPA_WEBHOOK_SECRET=whsec_xxxxxxxx
   CHAPA_BASE_URL=https://api.chapa.co
   ```
3. Configure the callback/webhook URL in the Chapa dashboard to the billing host:
   `https://hospitality.betanor.et/api/billing/chapa/webhook`.
4. `ChapaHttpGateway` then calls, server-side:
   - `POST https://api.chapa.co/v1/transaction/initialize`
   - `GET  https://api.chapa.co/v1/transaction/verify/{tx_ref}`
5. Verify end-to-end in sandbox: forged signature rejected, duplicate callback →
   one activation, wrong amount/ref rejected, missed-webhook reconciliation,
   renewal. Report **actual** results; do not claim completion otherwise.

Provider docs: Accept Payments, Verify Payments, Webhooks
(https://developer.chapa.co). Confirm settlement, refunds, fees and whether
automatic recurring authorisation is supported **before** any live launch.

## Separation guarantees (enforced)

- Tenant guest/POS payments are a separate domain; a tenant can never see or use
  Betanor's merchant credentials.
- Invoices are priced server-side from a stored snapshot; the browser never sets
  the amount. Browser return is informational — only server verification
  activates a plan.
