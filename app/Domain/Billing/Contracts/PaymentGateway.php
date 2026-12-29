<?php

declare(strict_types=1);

namespace App\Domain\Billing\Contracts;

use App\Domain\Billing\Models\PaymentAttempt;

interface PaymentGateway
{
    /** Create a hosted checkout for an attempt; returns the redirect URL. */
    public function initialize(PaymentAttempt $attempt, string $callbackUrl, string $returnUrl): InitializeResult;

    /** Verify a transaction directly with the provider (server-side). */
    public function verify(string $txRef): VerificationResult;

    /** Validate an inbound webhook's authenticated signature. */
    public function verifySignature(string $rawBody, ?string $signatureHeader): bool;

    /** True for the non-production simulator (never used for live money). */
    public function isSimulated(): bool;
}
