<?php

declare(strict_types=1);

namespace App\Domain\Commercial\Exceptions;

use RuntimeException;

class FeatureNotEntitledException extends RuntimeException
{
    public function __construct(public readonly string $featureKey)
    {
        parent::__construct(sprintf('Feature "%s" is not enabled for this subscription.', $featureKey));
    }
}
