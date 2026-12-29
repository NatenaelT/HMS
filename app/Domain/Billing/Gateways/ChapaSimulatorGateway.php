<?php

declare(strict_types=1);

namespace App\Domain\Billing\Gateways;

use App\Domain\Billing\Contracts\InitializeResult;
use App\Domain\Billing\Contracts\PaymentGateway;
use App\Domain\Billing\Contracts\VerificationResult;
use App\Domain\Billing\Models\PaymentAttempt;

/**
 * NON-PRODUCTION Chapa simulator. It NEVER contacts Chapa and NEVER moves real
 * money. It exists so local development and automated tests can exercise the
 * full subscription-payment workflow — initialize, webhook signature, server
 * verification, activation, duplicate/forged/wrong-amount handling — without
 * live credentials (Master Prompt §4/§8, BIL-08, AT-16).
 *
 * Outcomes default to "success echoing the attempt's amount". Tests may program
 * a different outcome per tx_ref with program().
 */
final class ChapaSimulatorGateway implements PaymentGateway
{
    /** @var array<string, array{status: string, amount_minor: int|null, currency: string|null}> */
    private static array $programmed = [];

    public function isSimulated(): bool
    {
        return true;
    }

    public static function program(string $txRef, string $status = 'success', ?int $amountMinor = null, ?string $currency = null): void
    {
        self::$programmed[$txRef] = ['status' => $status, 'amount_minor' => $amountMinor, 'currency' => $currency];
    }

    public static function reset(): void
    {
        self::$programmed = [];
    }

    public function initialize(PaymentAttempt $attempt, string $callbackUrl, string $returnUrl): InitializeResult
    {
        // A clearly-labelled fake hosted-checkout URL.
        $url = url('/_sim/chapa/checkout?tx_ref='.urlencode($attempt->tx_ref));

        return new InitializeResult(
            checkoutUrl: $url,
            simulated: true,
            raw: ['message' => 'SIMULATED checkout — no real payment', 'callback' => $callbackUrl, 'return' => $returnUrl],
        );
    }

    public function verify(string $txRef): VerificationResult
    {
        $attempt = PaymentAttempt::acrossTenants()->where('tx_ref', $txRef)->first();

        $amount = $attempt?->amount_minor ?? 0;
        $currency = $attempt?->currency ?? 'ETB';

        $outcome = self::$programmed[$txRef] ?? ['status' => 'success', 'amount_minor' => null, 'currency' => null];

        return new VerificationResult(
            status: $outcome['status'],
            txRef: $txRef,
            amountMinor: $outcome['amount_minor'] ?? $amount,
            currency: $outcome['currency'] ?? $currency,
            simulated: true,
            raw: ['simulator' => true],
        );
    }

    public function verifySignature(string $rawBody, ?string $signatureHeader): bool
    {
        if ($signatureHeader === null || $signatureHeader === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $this->webhookSecret());

        return hash_equals($expected, $signatureHeader);
    }

    /** Helper for tests/local tooling to sign a simulated webhook body. */
    public function sign(string $rawBody): string
    {
        return hash_hmac('sha256', $rawBody, $this->webhookSecret());
    }

    private function webhookSecret(): string
    {
        // Falls back to a fixed local-only simulator secret when none configured.
        return (string) (config('betanor.chapa.webhook_secret') ?: 'simulator-local-webhook-secret');
    }
}
