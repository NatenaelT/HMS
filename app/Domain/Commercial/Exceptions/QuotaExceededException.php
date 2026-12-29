<?php

declare(strict_types=1);

namespace App\Domain\Commercial\Exceptions;

use RuntimeException;

class QuotaExceededException extends RuntimeException
{
    public function __construct(
        public readonly string $meterKey,
        public readonly int $limit,
        public readonly int $attempted,
    ) {
        parent::__construct(sprintf(
            'Capacity limit for "%s" reached (limit %d, attempted %d). Upgrade required.',
            $meterKey,
            $limit,
            $attempted,
        ));
    }
}
