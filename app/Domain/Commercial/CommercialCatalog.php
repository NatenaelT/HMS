<?php

declare(strict_types=1);

namespace App\Domain\Commercial;

use App\Domain\Commercial\Models\Addon;
use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\PlanVersion;
use Illuminate\Support\Collection;

/**
 * Read model for the public commercial site (spec §4).
 *
 * Builds the pricing / comparison catalogue from PUBLISHED plan records only —
 * prices, capacities and modules are data, never hardcoded in the website
 * (spec §3 "Do not hardcode pricing"). Draft/unpublished versions are excluded,
 * and incomplete/planned modules are not advertised as ready.
 */
final class CommercialCatalog
{
    /** The hospitality business types with dedicated landing pages (spec §3). */
    public const INDUSTRIES = [
        'restaurants' => 'Restaurants',
        'cafes' => 'Cafés',
        'bars' => 'Bars',
        'guesthouses' => 'Guesthouses',
        'boutique-hotels' => 'Boutique hotels',
        'full-service-hotels' => 'Full-service hotels',
        'luxury-hotels' => 'Luxury hotels',
        'resorts' => 'Resorts',
        'catering' => 'Catering companies',
        'hotel-groups' => 'Hotel groups',
    ];

    /**
     * Published packages with their latest published version, resolved to a
     * display-ready shape. No prices are invented: a billing cycle with no
     * configured price is simply omitted.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function packages(): Collection
    {
        return Plan::query()
            ->where('is_active', true)
            ->with(['versions' => fn ($q) => $q->where('state', 'published')->orderByDesc('version')])
            ->orderBy('sort_order')->orderBy('name')
            ->get()
            ->map(fn (Plan $plan) => $this->shapePlan($plan))
            ->filter()
            ->values();
    }

    /**
     * Packages targeting a given industry. Falls back to all packages when no
     * plan declares a target business type (so the page is never empty).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function packagesForIndustry(string $industry): Collection
    {
        $all = $this->packages();

        $targeted = $all->filter(fn (array $p) => in_array($industry, $p['target_business_types'], true));

        return $targeted->isNotEmpty() ? $targeted->values() : $all;
    }

    /**
     * The module comparison matrix: every module advertised by any published
     * package, plus which packages include it.
     *
     * @param  Collection<int, array<string, mixed>>  $packages
     * @return array{modules: array<int, array{key:string,name:string}>, matrix: array<string, array<string, bool>>}
     */
    public function comparison(Collection $packages): array
    {
        $modules = [];
        foreach ($packages as $pkg) {
            foreach ($pkg['included_modules'] as $m) {
                $modules[$m['key']] = $m['name'];
            }
        }
        ksort($modules);

        $matrix = [];
        foreach ($modules as $key => $name) {
            $row = [];
            foreach ($packages as $pkg) {
                $row[$pkg['key']] = collect($pkg['included_modules'])->contains(fn ($m) => $m['key'] === $key);
            }
            $matrix[$key] = $row;
        }

        return [
            'modules' => collect($modules)->map(fn ($name, $key) => ['key' => $key, 'name' => $name])->values()->all(),
            'matrix' => $matrix,
        ];
    }

    /** Active, customer-manageable add-ons for display. */
    public function addons(): Collection
    {
        return Addon::query()
            ->where('is_active', true)
            ->orderBy('sort_order')->orderBy('name')
            ->get();
    }

    /** @return array<string, mixed>|null */
    private function shapePlan(Plan $plan): ?array
    {
        /** @var PlanVersion|null $version */
        $version = $plan->versions->first();

        if ($version === null) {
            return null; // no published version -> not sellable, not advertised
        }

        $version->loadMissing(['features', 'limits.meter']);

        $prices = array_filter([
            'monthly' => $version->price_minor ?: null,
            'quarterly' => $version->quarterly_price_minor ?: null,
            'annual' => $version->annual_price_minor ?: null,
        ], fn ($v) => $v !== null);

        return [
            'key' => $plan->key,
            'name' => $plan->name,
            'description' => $plan->description,
            'currency' => $version->currency,
            'prices' => $prices,
            'setup_fee_minor' => (int) $version->setup_fee_minor,
            'trial_days' => (int) $version->trial_days,
            'grace_days' => (int) $version->grace_days,
            'support_level' => $version->premium_support ? 'Premium' : 'Standard',
            'target_business_types' => (array) ($plan->target_business_types ?? []),
            'included_modules' => $version->features
                ->filter(fn ($f) => ! (bool) ($f->pivot->is_optional ?? false))
                ->map(fn ($f) => ['key' => $f->key, 'name' => $f->name])->values()->all(),
            'optional_modules' => $version->features
                ->filter(fn ($f) => (bool) ($f->pivot->is_optional ?? false))
                ->map(fn ($f) => ['key' => $f->key, 'name' => $f->name])->values()->all(),
            'capacities' => $version->limits->map(fn ($l) => [
                'name' => $l->meter?->name ?? $l->capacity_meter_id,
                'soft' => $l->soft_limit,
                'hard' => $l->hard_limit,
            ])->values()->all(),
            'version_id' => $version->id,
        ];
    }
}
