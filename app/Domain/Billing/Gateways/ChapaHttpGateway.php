<?php

declare(strict_types=1);

namespace App\Domain\Billing\Gateways;

use App\Domain\Billing\Contracts\InitializeResult;
use App\Domain\Billing\Contracts\PaymentGateway;
use App\Domain\Billing\Contracts\VerificationResult;
use App\Domain\Billing\Models\PaymentAttempt;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Real Chapa HTTP adapter (https://developer.chapa.co). Dormant until
 * CHAPA_DRIVER is test/live AND a secret key is present in the environment.
 * It is NOT exercised in Phase 1 because merchant credentials are not yet
 * verified/authorised — do not claim sandbox success without real keys
 * (Master Prompt §4, BIL-02/03/04, §8.5).
 *
 * Endpoints:
 *   POST {base}/v1/transaction/initialize
 *   GET  {base}/v1/transaction/verify/{tx_ref}
 */
final class ChapaHttpGateway implements PaymentGateway
{
    public function isSimulated(): bool
    {
        return false;
    }

    public function initialize(PaymentAttempt $attempt, string $callbackUrl, string $returnUrl): InitializeResult
    {
        $invoice = $attempt->invoice;

        $response = Http::withToken($this->secretKey())
            ->asJson()
            ->post($this->baseUrl().'/v1/transaction/initialize', [
                // Chapa amounts are major units; convert from integer minor units.
                'amount' => number_format($attempt->amount_minor / 100, 2, '.', ''),
                'currency' => $attempt->currency,
                'tx_ref' => $attempt->tx_ref,
                'callback_url' => $callbackUrl,
                'return_url' => $returnUrl,
            ]);

        if (! $response->successful() || data_get($response->json(), 'status') !== 'success') {
            throw new RuntimeException('Chapa initialize failed: '.$response->body());
        }

        return new InitializeResult(
            checkoutUrl: (string) data_get($response->json(), 'data.checkout_url'),
            simulated: false,
            raw: $response->json(),
        );
    }

    public function verify(string $txRef): VerificationResult
    {
        $response = Http::withToken($this->secretKey())
            ->get($this->baseUrl().'/v1/transaction/verify/'.urlencode($txRef));

        $json = $response->json() ?? [];
        $data = data_get($json, 'data', []);

        $providerStatus = (string) data_get($data, 'status', 'pending');
        $status = match ($providerStatus) {
            'success' => 'success',
            'failed', 'cancelled' => 'failed',
            default => 'pending',
        };

        return new VerificationResult(
            status: $status,
            txRef: $txRef,
            amountMinor: (int) round(((float) data_get($data, 'amount', 0)) * 100),
            currency: (string) data_get($data, 'currency', 'ETB'),
            simulated: false,
            raw: $json,
        );
    }

    public function verifySignature(string $rawBody, ?string $signatureHeader): bool
    {
        if ($signatureHeader === null || $signatureHeader === '') {
            return false;
        }

        // Chapa signs the webhook with the configured webhook secret (HMAC-SHA256).
        $expected = hash_hmac('sha256', $rawBody, $this->webhookSecret());

        return hash_equals($expected, $signatureHeader);
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('betanor.chapa.base_url', 'https://api.chapa.co'), '/');
    }

    private function secretKey(): string
    {
        $key = config('betanor.chapa.secret_key');

        if (empty($key)) {
            throw new RuntimeException('CHAPA_SECRET_KEY is not configured; the live adapter cannot run.');
        }

        return (string) $key;
    }

    private function webhookSecret(): string
    {
        return (string) config('betanor.chapa.webhook_secret');
    }
}
