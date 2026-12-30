<?php

declare(strict_types=1);

namespace App\Domain\Commercial;

use App\Domain\Commercial\Exceptions\PackageBuilderException;
use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\PlanVersion;
use App\Domain\Commercial\Models\PlanVersionLimit;
use Illuminate\Support\Facades\DB;

/**
 * No-code subscription package builder (brief §9). All pricing is integer minor
 * units. Versioning is the safety net: published versions are immutable, so
 * editing a package never alters a subscriber's contracted entitlements — edits
 * happen on a NEW draft version that becomes current only once published.
 */
class PackageBuilder
{
    /**
     * @param  array<string, mixed>  $planData  key, name, description, target_business_types, sort_order
     * @param  array<string, mixed>  $versionData  see applyVersion()
     */
    public function createPackage(array $planData, array $versionData): Plan
    {
        return DB::transaction(function () use ($planData, $versionData) {
            $plan = Plan::create([
                'key' => $planData['key'],
                'name' => $planData['name'],
                'description' => $planData['description'] ?? null,
                'target_business_types' => $planData['target_business_types'] ?? [],
                'is_active' => true,
                'sort_order' => $planData['sort_order'] ?? 0,
            ]);

            $version = $plan->versions()->create([
                'version' => 1,
                'state' => 'draft',
                'currency' => strtoupper($versionData['currency'] ?? 'ETB'),
            ]);

            $this->applyVersion($version, $versionData);

            return $plan->fresh();
        });
    }

    /**
     * Apply pricing, modules and capacity to a DRAFT version. Refuses to mutate a
     * published/retired version (contract stability, brief §9).
     *
     * @param  array<string, mixed>  $data
     *                                      currency, billing_period, price_minor, quarterly_price_minor,
     *                                      annual_price_minor, setup_fee_minor, trial_days, grace_days,
     *                                      premium_support, included_feature_ids[], optional_feature_ids[],
     *                                      limits[capacity_meter_id => ['soft'=>?int,'hard'=>?int]]
     */
    public function applyVersion(PlanVersion $version, array $data): PlanVersion
    {
        if (! $version->isDraft()) {
            throw new PackageBuilderException('Only draft versions can be edited. Create a new version to change a published package.');
        }

        return DB::transaction(function () use ($version, $data) {
            $version->update([
                'currency' => strtoupper($data['currency'] ?? $version->currency),
                'billing_period' => $data['billing_period'] ?? $version->billing_period,
                'price_minor' => (int) ($data['price_minor'] ?? 0),
                'quarterly_price_minor' => $this->nullableMinor($data['quarterly_price_minor'] ?? null),
                'annual_price_minor' => $this->nullableMinor($data['annual_price_minor'] ?? null),
                'setup_fee_minor' => (int) ($data['setup_fee_minor'] ?? 0),
                'trial_days' => (int) ($data['trial_days'] ?? 0),
                'grace_days' => (int) ($data['grace_days'] ?? 0),
                'premium_support' => (bool) ($data['premium_support'] ?? false),
            ]);

            // Modules: included + optional, deduped (included wins over optional).
            $included = collect($data['included_feature_ids'] ?? [])->map(fn ($id) => (int) $id)->unique();
            $optional = collect($data['optional_feature_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->reject(fn ($id) => $included->contains($id));

            $sync = [];
            foreach ($included as $id) {
                $sync[$id] = ['is_optional' => false];
            }
            foreach ($optional as $id) {
                $sync[$id] = ['is_optional' => true];
            }
            $version->features()->sync($sync);

            // Capacity limits: replace wholesale.
            $version->limits()->delete();
            foreach ($data['limits'] ?? [] as $meterId => $limit) {
                $soft = $this->nullableMinor($limit['soft'] ?? null);
                $hard = $this->nullableMinor($limit['hard'] ?? null);
                if ($soft === null && $hard === null) {
                    continue; // unlimited / unset
                }
                PlanVersionLimit::create([
                    'plan_version_id' => $version->id,
                    'capacity_meter_id' => (int) $meterId,
                    'soft_limit' => $soft,
                    'hard_limit' => $hard,
                ]);
            }

            return $version->fresh();
        });
    }

    /** Publish a draft version; it becomes the current sellable version. */
    public function publish(PlanVersion $version): PlanVersion
    {
        if (! $version->isDraft()) {
            throw new PackageBuilderException('Only a draft version can be published.');
        }

        $version->update(['state' => 'published', 'effective_at' => now()]);

        return $version;
    }

    /** Create a new draft version cloned from the plan's latest version. */
    public function newDraftVersion(Plan $plan): PlanVersion
    {
        $source = $plan->latestVersion();
        if ($source === null) {
            throw new PackageBuilderException('Package has no version to base a new draft on.');
        }
        if ($source->isDraft()) {
            return $source; // already an editable draft
        }

        return DB::transaction(function () use ($plan, $source) {
            $draft = $plan->versions()->create([
                'version' => ($plan->versions()->max('version') ?? 0) + 1,
                'state' => 'draft',
                'currency' => $source->currency,
                'billing_period' => $source->billing_period,
                'price_minor' => $source->price_minor,
                'quarterly_price_minor' => $source->quarterly_price_minor,
                'annual_price_minor' => $source->annual_price_minor,
                'setup_fee_minor' => $source->setup_fee_minor,
                'trial_days' => $source->trial_days,
                'grace_days' => $source->grace_days,
                'premium_support' => $source->premium_support,
            ]);

            $sync = [];
            foreach ($source->features as $feature) {
                $sync[$feature->id] = ['is_optional' => (bool) $feature->pivot->is_optional];
            }
            $draft->features()->sync($sync);

            foreach ($source->limits as $limit) {
                PlanVersionLimit::create([
                    'plan_version_id' => $draft->id,
                    'capacity_meter_id' => $limit->capacity_meter_id,
                    'soft_limit' => $limit->soft_limit,
                    'hard_limit' => $limit->hard_limit,
                ]);
            }

            return $draft;
        });
    }

    /** Duplicate a whole package into a new draft package. */
    public function duplicatePackage(Plan $plan, string $newKey, string $newName): Plan
    {
        $source = $plan->latestVersion();

        return DB::transaction(function () use ($plan, $source, $newKey, $newName) {
            $copy = Plan::create([
                'key' => $newKey,
                'name' => $newName,
                'description' => $plan->description,
                'target_business_types' => $plan->target_business_types ?? [],
                'is_active' => false, // copies start inactive until reviewed
                'sort_order' => $plan->sort_order,
            ]);

            $version = $copy->versions()->create([
                'version' => 1,
                'state' => 'draft',
                'currency' => $source?->currency ?? 'ETB',
                'billing_period' => $source?->billing_period ?? 'monthly',
                'price_minor' => $source?->price_minor ?? 0,
                'quarterly_price_minor' => $source?->quarterly_price_minor,
                'annual_price_minor' => $source?->annual_price_minor,
                'setup_fee_minor' => $source?->setup_fee_minor ?? 0,
                'trial_days' => $source?->trial_days ?? 0,
                'grace_days' => $source?->grace_days ?? 0,
                'premium_support' => $source?->premium_support ?? false,
            ]);

            if ($source !== null) {
                $sync = [];
                foreach ($source->features as $feature) {
                    $sync[$feature->id] = ['is_optional' => (bool) $feature->pivot->is_optional];
                }
                $version->features()->sync($sync);
                foreach ($source->limits as $limit) {
                    PlanVersionLimit::create([
                        'plan_version_id' => $version->id,
                        'capacity_meter_id' => $limit->capacity_meter_id,
                        'soft_limit' => $limit->soft_limit,
                        'hard_limit' => $limit->hard_limit,
                    ]);
                }
            }

            return $copy->fresh();
        });
    }

    public function setActive(Plan $plan, bool $active): void
    {
        $plan->update(['is_active' => $active]);
    }

    private function nullableMinor(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }
}
