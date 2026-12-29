<?php

declare(strict_types=1);

namespace App\Domain\Crm\Services;

use App\Domain\Crm\Models\Customer;

/**
 * Consent gate for outbound guest communication (CRM-03). Marketing messages
 * require explicit marketing consent; transactional (service) messages are
 * allowed unless the guest has opted out of service contact. This is the single
 * decision point any messaging channel must call before sending.
 */
class ConsentGate
{
    public const MARKETING = 'marketing';

    public const SERVICE = 'service';

    public function allows(Customer $customer, string $channel): bool
    {
        return match ($channel) {
            self::MARKETING => (bool) $customer->consent_marketing,
            self::SERVICE => (bool) $customer->consent_service,
            default => false,
        };
    }
}
