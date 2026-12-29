<?php

declare(strict_types=1);

namespace App\Domain\Registry;

use App\Domain\Tenancy\Models\Tenant;

final class HostResolution
{
    public const PLATFORM_ADMIN = 'platform_admin';

    public const BILLING = 'billing';

    public const TENANT = 'tenant';

    public function __construct(
        public readonly string $type,
        public readonly ?Tenant $tenant = null,
    ) {}

    public function isTenant(): bool
    {
        return $this->type === self::TENANT;
    }

    public function isPlatform(): bool
    {
        return $this->type === self::PLATFORM_ADMIN || $this->type === self::BILLING;
    }
}
