<?php

declare(strict_types=1);

namespace App\Domain\Commercial;

use App\Domain\Commercial\Exceptions\FeatureNotEntitledException;
use App\Domain\Commercial\Exceptions\QuotaExceededException;
use App\Domain\Commercial\Models\CapacityMeter;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Commercial\Models\UsageMeterEvent;
use App\Domain\Tenancy\Models\Outlet;
use App\Domain\Tenancy\Models\Property;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;

/**
 * Enforces feature entitlements and capacity limits on the SERVER (SRS §4,
 * PLT-08/09). Limits/prices are data, never hard-coded. Effective limit =
 * negotiated override (if any) else the plan version's limit; null = unlimited.
 *
 * All reads/writes run inside the target tenant's context so the tenant scope
 * applies naturally (defense-in-depth), and usage metering is idempotent: a
 * replayed source_key counts once (AT-17).
 */
final class QuotaService
{
    /** Resource meters counted from live rows. */
    private const RESOURCE_COUNTERS = [
        'outlets' => Outlet::class,
        'properties' => Property::class,
    ];

    public function __construct(private readonly TenantContext $context) {}

    public function activeSubscription(Tenant $tenant): ?Subscription
    {
        return $this->context->withTenant($tenant, fn () => Subscription::query()
            ->whereIn('state', Subscription::ACTIVE_STATES)
            ->with('planVersion.features', 'planVersion.limits', 'overrides')
            ->latest('id')
            ->first());
    }

    public function isFeatureEnabled(Tenant $tenant, string $featureKey): bool
    {
        $subscription = $this->activeSubscription($tenant);

        return $subscription !== null
            && $subscription->isEntitled()
            && $subscription->planVersion->hasFeature($featureKey);
    }

    public function requireFeature(Tenant $tenant, string $featureKey): void
    {
        if (! $this->isFeatureEnabled($tenant, $featureKey)) {
            throw new FeatureNotEntitledException($featureKey);
        }
    }

    public function hardLimit(Tenant $tenant, string $meterKey): ?int
    {
        return $this->limit($tenant, $meterKey, 'hard_limit');
    }

    public function softLimit(Tenant $tenant, string $meterKey): ?int
    {
        return $this->limit($tenant, $meterKey, 'soft_limit');
    }

    public function currentUsage(Tenant $tenant, string $meterKey): int
    {
        return (int) $this->context->withTenant($tenant, function () use ($meterKey) {
            if (isset(self::RESOURCE_COUNTERS[$meterKey])) {
                /** @var class-string<Model> $model */
                $model = self::RESOURCE_COUNTERS[$meterKey];

                return $model::query()->count();
            }

            $meter = $this->meter($meterKey);
            if ($meter === null) {
                return 0;
            }

            return (int) UsageMeterEvent::query()
                ->where('capacity_meter_id', $meter->id)
                ->sum('quantity');
        });
    }

    /**
     * @return array{meter: string, usage: int, attempted: int, hard_limit: int|null, soft_limit: int|null, status: string}
     */
    public function check(Tenant $tenant, string $meterKey, int $delta = 1): array
    {
        $usage = $this->currentUsage($tenant, $meterKey);
        $attempted = $usage + $delta;
        $hard = $this->hardLimit($tenant, $meterKey);
        $soft = $this->softLimit($tenant, $meterKey);

        $status = 'allowed';
        if ($hard !== null && $attempted > $hard) {
            $status = 'hard_blocked';
        } elseif ($soft !== null && $attempted > $soft) {
            $status = 'soft_warning';
        }

        return [
            'meter' => $meterKey,
            'usage' => $usage,
            'attempted' => $attempted,
            'hard_limit' => $hard,
            'soft_limit' => $soft,
            'status' => $status,
        ];
    }

    public function enforce(Tenant $tenant, string $meterKey, int $delta = 1): void
    {
        $result = $this->check($tenant, $meterKey, $delta);

        if ($result['status'] === 'hard_blocked') {
            throw new QuotaExceededException($meterKey, (int) $result['hard_limit'], $result['attempted']);
        }
    }

    /** Idempotent usage event: a repeated source_key is counted once (PLT-09). */
    public function recordEvent(Tenant $tenant, string $meterKey, string $sourceKey, int $quantity = 1): UsageMeterEvent
    {
        return $this->context->withTenant($tenant, function () use ($meterKey, $sourceKey, $quantity) {
            $meter = $this->meter($meterKey);
            if ($meter === null) {
                throw new \InvalidArgumentException("Unknown capacity meter: {$meterKey}");
            }

            return UsageMeterEvent::firstOrCreate(
                ['capacity_meter_id' => $meter->id, 'source_key' => $sourceKey],
                ['quantity' => $quantity, 'occurred_at' => now()],
            );
        });
    }

    private function limit(Tenant $tenant, string $meterKey, string $column): ?int
    {
        $subscription = $this->activeSubscription($tenant);
        if ($subscription === null) {
            return $column === 'hard_limit' ? 0 : null; // no entitlement => no new capacity
        }

        $meter = $this->meter($meterKey);
        if ($meter === null) {
            return null;
        }

        $override = $subscription->overrides
            ->where('capacity_meter_id', $meter->id)
            ->sortByDesc('effective_at')
            ->first();

        if ($override !== null && $override->{$column} !== null) {
            return (int) $override->{$column};
        }

        $planLimit = $subscription->planVersion->limits->firstWhere('capacity_meter_id', $meter->id);

        return $planLimit?->{$column} !== null ? (int) $planLimit->{$column} : null;
    }

    /** @var array<string, CapacityMeter|null> */
    private array $meterCache = [];

    private function meter(string $key): ?CapacityMeter
    {
        return $this->meterCache[$key] ??= CapacityMeter::query()->where('key', $key)->first();
    }
}
