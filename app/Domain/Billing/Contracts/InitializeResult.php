<?php

declare(strict_types=1);

namespace App\Domain\Billing\Contracts;

final class InitializeResult
{
    public function __construct(
        public readonly string $checkoutUrl,
        public readonly bool $simulated,
        public readonly array $raw = [],
    ) {}
}
