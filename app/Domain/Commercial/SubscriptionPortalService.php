<?php

declare(strict_types=1);

namespace App\Domain\Commercial;

use App\Domain\Billing\Models\PaymentAttempt;
use App\Domain\Billing\Models\SubscriptionReceipt;
use App\Domain\Commercial\Models\Addon;
use App\Domain\Registry\Models\ErpModule;
use App\Domain\Tenancy\Models\Membership;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Collection;

/**
 * Read-only view model for the tenant subscription portal (brief §25): what the
 * current plan includes (modules, optional add-ons), capacity usage, and the
 * payment history. Entitlements come from the active subscription only. This
 * service never changes paid entitlements — upgrades go through billing checkout.
 */
class SubscriptionPortalService
{
    private const METERS = [
        'properties' => 'Properties', 'outlets' => 'Outlets', 'rooms' => 'Rooms',
        'pos_devices' => 'POS devices', 'active_staff' => 'Active staff', 'storage' => 'Storage',
    ];

    public function __construct(
        private readonly TenantContext $context,
        private readonly QuotaService $quota,
    ) {}

    public function forTenant(Tenant $tenant): array
    {
        $subscription = $this->quota->activeSubscription($tenant);

        return [
            'modules' => $this->modules($subscription),
            'addons' => $this->addons($subscription),
            'capacity' => $this->capacity($tenant),
            'payments' => $this->context->withTenant($tenant, fn () => $this->payments($tenant)),
            'receipts' => $this->context->withTenant($tenant, fn () => $this->receipts($tenant)),
        ];
    }

    /** @return Collection<int, SubscriptionReceipt> issued payment receipts (§31) */
    private function receipts(Tenant $tenant): Collection
    {
        return SubscriptionReceipt::query()
            ->where('tenant_id', $tenant->id)
            ->latest('issued_at')
            ->limit(10)
            ->get();
    }

    /** @return array{included: array<int,string>, optional: array<int,string>} module display names */
    private function modules($subscription): array
    {
        if ($subscription === null) {
            return ['included' => [], 'optional' => []];
        }

        $features = $subscription->planVersion->features;
        $included = $features->where('pivot.is_optional', false)->pluck('key');
        $optional = $features->where('pivot.is_optional', true)->pluck('key');

        $names = fn (Collection $keys) => ErpModule::query()
            ->whereIn('feature_key', $keys->all())
            ->orderBy('sort_order')
            ->pluck('name_en')
            ->all();

        return ['included' => $names($included), 'optional' => $names($optional)];
    }

    /** Add-ons offered for the current plan (available to purchase, not yet owned). */
    private function addons($subscription): Collection
    {
        if ($subscription === null) {
            return collect();
        }

        $planId = $subscription->planVersion->plan_id;

        return Addon::query()
            ->where('is_active', true)
            ->whereHas('plans', fn ($q) => $q->where('plans.id', $planId))
            ->orderBy('name')
            ->get();
    }

    /** @return array<int, array<string,mixed>> only meters the plan constrains */
    private function capacity(Tenant $tenant): array
    {
        $rows = [];
        foreach (self::METERS as $key => $label) {
            $hard = $this->quota->hardLimit($tenant, $key);
            $soft = $this->quota->softLimit($tenant, $key);
            if ($hard === null && $soft === null) {
                continue;
            }

            $usage = $key === 'active_staff'
                ? Membership::query()->where('tenant_id', $tenant->id)->where('status', 'active')->count()
                : $this->quota->currentUsage($tenant, $key);

            $limit = $hard ?? $soft;
            $rows[] = [
                'label' => $label,
                'usage' => $usage,
                'limit' => $limit,
                'percent' => $limit ? min(100, (int) round($usage / max(1, $limit) * 100)) : 0,
                'near' => $soft !== null && $usage >= $soft,
            ];
        }

        return $rows;
    }

    /** @return Collection<int, PaymentAttempt> */
    private function payments(Tenant $tenant): Collection
    {
        return PaymentAttempt::query()
            ->where('tenant_id', $tenant->id)
            ->latest()
            ->limit(10)
            ->get();
    }
}
