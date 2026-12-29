<?php

declare(strict_types=1);

namespace App\Domain\Billing\Contracts;

/**
 * Normalised result of a server-side payment verification.
 * status: success | pending | failed
 */
final class VerificationResult
{
    public function __construct(
        public readonly string $status,
        public readonly string $txRef,
        public readonly int $amountMinor,
        public readonly string $currency,
        public readonly bool $simulated,
        public readonly array $raw = [],
    ) {}

    public function isSuccess(): bool
    {
        return $this->status === 'success';
    }
}
