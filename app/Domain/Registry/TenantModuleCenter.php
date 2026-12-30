<?php

declare(strict_types=1);

namespace App\Domain\Registry;

use App\Domain\Commercial\QuotaService;
use App\Domain\Registry\Models\ErpModule;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Support\Collection;

/**
 * Computes the tenant module control center view (brief §21). Maps the central
 * registry against the tenant's active subscription entitlements to classify
 * each module: active, entitled-but-coming-soon, available add-on, upgrade
 * required, or roadmap. Unpaid/unentitled implemented modules are "locked".
 */
class TenantModuleCenter
{
    public function __construct(private readonly QuotaService $quota) {}

    /**
     * @return array{
     *   groups: Collection<string, Collection<int, array<string,mixed>>>,
     *   counts: array<string,int>,
     *   has_subscription: bool
     * }
     */
    public function forTenant(Tenant $tenant): array
    {
        $subscription = $this->quota->activeSubscription($tenant);
        $entitled = $subscription !== null && $subscription->isEntitled();

        $included = collect();
        $optional = collect();
        if ($subscription !== null) {
            $version = $subscription->planVersion;
            $included = $version->features->where('pivot.is_optional', false)->pluck('key');
            $optional = $version->features->where('pivot.is_optional', true)->pluck('key');
        }

        $counts = ['active' => 0, 'included_pending' => 0, 'optional' => 0, 'upgrade_required' => 0, 'roadmap' => 0];

        $rows = ErpModule::query()->orderBy('sort_order')->get()->map(function (ErpModule $m) use ($included, $optional, $entitled, &$counts) {
            $implemented = $m->implementation_status === 'implemented';
            $inIncluded = $m->feature_key !== null && $included->contains($m->feature_key);
            $inOptional = $m->feature_key !== null && $optional->contains($m->feature_key);

            $status = match (true) {
                $m->feature_key === null => 'roadmap',
                $inIncluded && $entitled && $implemented => 'active',
                $inIncluded && $entitled && ! $implemented => 'included_pending',
                $inOptional => 'optional',
                $implemented => 'upgrade_required',
                default => 'roadmap',
            };
            $counts[$status]++;

            return [
                'module' => $m,
                'status' => $status,
                'locked' => in_array($status, ['upgrade_required', 'optional'], true),
            ];
        });

        return [
            'groups' => $rows->groupBy(fn ($r) => $r['module']->category),
            'counts' => $counts,
            'has_subscription' => $subscription !== null,
        ];
    }
}
