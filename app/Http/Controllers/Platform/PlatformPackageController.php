<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Domain\Access\AccessManager;
use App\Domain\Access\Audit;
use App\Domain\Commercial\Models\CapacityMeter;
use App\Domain\Commercial\Models\Feature;
use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\PlanVersion;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Commercial\PackageBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * No-code subscription package builder admin (brief §9, §34 Products →
 * Subscription Packages). Create/edit/duplicate/publish/version packages with
 * module and capacity assignment. Published versions stay immutable so existing
 * subscriber contracts are never silently changed.
 */
class PlatformPackageController
{
    public const BUSINESS_TYPES = [
        'restaurant' => 'Restaurant',
        'cafe' => 'Café',
        'bar' => 'Bar',
        'guesthouse' => 'Guesthouse',
        'hotel' => 'Hotel',
        'resort' => 'Resort',
        'catering' => 'Catering company',
        'hotel_group' => 'Hotel group',
    ];

    public const BILLING_PERIODS = ['monthly' => 'Monthly', 'quarterly' => 'Quarterly', 'annual' => 'Annual'];

    public function __construct(
        private readonly AccessManager $access,
        private readonly PackageBuilder $builder,
    ) {}

    public function index(): View
    {
        $this->authorizeView();

        $plans = Plan::query()
            ->with(['versions' => fn ($q) => $q->orderByDesc('version')])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $subscriberCounts = Subscription::acrossTenants()
            ->get()
            ->groupBy('plan_version_id')
            ->map->count();

        return view('platform.packages.index', [
            'plans' => $plans,
            'subscriberCounts' => $subscriberCounts,
            'canManage' => $this->canManage(),
        ]);
    }

    public function create(): View
    {
        $this->authorizeManage();

        return view('platform.packages.create', $this->catalog() + [
            'nextKeyHint' => '',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeManage();

        $data = $this->validatePackage($request, true);

        $plan = $this->builder->createPackage(
            [
                'key' => $data['key'],
                'name' => $data['name'],
                'description' => $data['description'],
                'target_business_types' => $data['target_business_types'],
                'sort_order' => $data['sort_order'],
            ],
            $data['version'],
        );

        Audit::record('platform.package.created', null, 'plan', (string) $plan->id, null, ['key' => $plan->key]);

        return redirect()
            ->route('platform.packages.show', $plan)
            ->with('status', "Package “{$plan->name}” created as a draft.");
    }

    public function show(Plan $plan): View
    {
        $this->authorizeView();

        $plan->load(['versions' => fn ($q) => $q->orderByDesc('version')->with(['features', 'limits.meter'])]);

        return view('platform.packages.show', [
            'plan' => $plan,
            'businessTypes' => self::BUSINESS_TYPES,
            'subscriberCounts' => Subscription::acrossTenants()->get()->groupBy('plan_version_id')->map->count(),
            'canManage' => $this->canManage(),
        ]);
    }

    public function editVersion(Plan $plan, PlanVersion $version): View
    {
        $this->authorizeManage();
        $this->assertVersionBelongs($plan, $version);
        abort_unless($version->isDraft(), 403, 'Only draft versions are editable.');

        $version->load(['features', 'limits']);

        return view('platform.packages.version', $this->catalog() + [
            'plan' => $plan,
            'version' => $version,
            'includedIds' => $version->includedFeatures()->pluck('feature_catalog.id')->all(),
            'optionalIds' => $version->optionalFeatures()->pluck('feature_catalog.id')->all(),
            'limitMap' => $version->limits->keyBy('capacity_meter_id'),
        ]);
    }

    public function updateVersion(Request $request, Plan $plan, PlanVersion $version): RedirectResponse
    {
        $this->authorizeManage();
        $this->assertVersionBelongs($plan, $version);
        abort_unless($version->isDraft(), 403, 'Only draft versions are editable.');

        $data = $this->validatePackage($request, false);
        $this->builder->applyVersion($version, $data['version']);

        Audit::record('platform.package.version_updated', null, 'plan_version', (string) $version->id, null, [
            'plan' => $plan->key,
            'version' => $version->version,
        ]);

        return redirect()
            ->route('platform.packages.show', $plan)
            ->with('status', "Draft v{$version->version} of “{$plan->name}” saved.");
    }

    public function publishVersion(Plan $plan, PlanVersion $version): RedirectResponse
    {
        $this->authorizeManage();
        $this->assertVersionBelongs($plan, $version);

        $this->builder->publish($version);

        Audit::record('platform.package.published', null, 'plan_version', (string) $version->id, null, [
            'plan' => $plan->key,
            'version' => $version->version,
        ]);

        return redirect()
            ->route('platform.packages.show', $plan)
            ->with('status', "Published v{$version->version} of “{$plan->name}”.");
    }

    public function newVersion(Plan $plan): RedirectResponse
    {
        $this->authorizeManage();

        $draft = $this->builder->newDraftVersion($plan);

        return redirect()
            ->route('platform.packages.version.edit', [$plan, $draft])
            ->with('status', "Editing draft v{$draft->version}.");
    }

    public function duplicate(Plan $plan): RedirectResponse
    {
        $this->authorizeManage();

        $key = Str::of($plan->key)->append('_copy')->toString();
        $i = 2;
        while (Plan::where('key', $key)->exists()) {
            $key = Str::of($plan->key)->append('_copy'.$i)->toString();
            $i++;
        }

        $copy = $this->builder->duplicatePackage($plan, $key, $plan->name.' (copy)');

        Audit::record('platform.package.duplicated', null, 'plan', (string) $copy->id, null, [
            'from' => $plan->key,
            'to' => $copy->key,
        ]);

        return redirect()
            ->route('platform.packages.show', $copy)
            ->with('status', "Duplicated into draft package “{$copy->name}”.");
    }

    public function activate(Plan $plan): RedirectResponse
    {
        $this->authorizeManage();
        $this->builder->setActive($plan, true);
        Audit::record('platform.package.activated', null, 'plan', (string) $plan->id);

        return back()->with('status', "“{$plan->name}” activated.");
    }

    public function deactivate(Plan $plan): RedirectResponse
    {
        $this->authorizeManage();
        $this->builder->setActive($plan, false);
        Audit::record('platform.package.deactivated', null, 'plan', (string) $plan->id);

        return back()->with('status', "“{$plan->name}” deactivated.");
    }

    // --- helpers -----------------------------------------------------------

    private function authorizeView(): void
    {
        abort_unless(
            $this->canManage() || $this->access->platformAllows(Auth::user(), 'platform.tenants.view'),
            403,
        );
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage(), 403);
    }

    private function canManage(): bool
    {
        return $this->access->platformAllows(Auth::user(), 'platform.plans.manage');
    }

    private function assertVersionBelongs(Plan $plan, PlanVersion $version): void
    {
        abort_unless($version->plan_id === $plan->id, 404);
    }

    /** @return array<string, mixed> */
    private function catalog(): array
    {
        return [
            'features' => Feature::orderBy('name')->get(),
            'meters' => CapacityMeter::orderBy('name')->get(),
            'businessTypes' => self::BUSINESS_TYPES,
            'billingPeriods' => self::BILLING_PERIODS,
        ];
    }

    /**
     * @return array{key?: string, name?: string, description?: ?string,
     *   target_business_types?: array<int,string>, sort_order?: int, version: array<string,mixed>}
     */
    private function validatePackage(Request $request, bool $withPlan): array
    {
        $rules = [
            'currency' => ['required', 'string', 'size:3'],
            'billing_period' => ['required', Rule::in(array_keys(self::BILLING_PERIODS))],
            'price' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'quarterly_price' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'annual_price' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'setup_fee' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'trial_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'grace_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'premium_support' => ['nullable', 'boolean'],
            'included_feature_ids' => ['nullable', 'array'],
            'included_feature_ids.*' => ['integer', Rule::exists('feature_catalog', 'id')],
            'optional_feature_ids' => ['nullable', 'array'],
            'optional_feature_ids.*' => ['integer', Rule::exists('feature_catalog', 'id')],
            'limits' => ['nullable', 'array'],
            'limits.*.soft' => ['nullable', 'integer', 'min:0'],
            'limits.*.hard' => ['nullable', 'integer', 'min:0'],
            'target_business_types' => ['nullable', 'array'],
            'target_business_types.*' => [Rule::in(array_keys(self::BUSINESS_TYPES))],
        ];

        if ($withPlan) {
            $rules['key'] = ['required', 'string', 'max:64', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('plans', 'key')];
            $rules['name'] = ['required', 'string', 'max:120'];
            $rules['description'] = ['nullable', 'string', 'max:2000'];
            $rules['sort_order'] = ['nullable', 'integer', 'min:0', 'max:9999'];
        }

        $v = $request->validate($rules);

        $version = [
            'currency' => $v['currency'],
            'billing_period' => $v['billing_period'],
            'price_minor' => $this->toMinor($v['price']),
            'quarterly_price_minor' => $this->toMinor($v['quarterly_price'] ?? null),
            'annual_price_minor' => $this->toMinor($v['annual_price'] ?? null),
            'setup_fee_minor' => $this->toMinor($v['setup_fee'] ?? null) ?? 0,
            'trial_days' => (int) ($v['trial_days'] ?? 0),
            'grace_days' => (int) ($v['grace_days'] ?? 0),
            'premium_support' => (bool) ($v['premium_support'] ?? false),
            'included_feature_ids' => $v['included_feature_ids'] ?? [],
            'optional_feature_ids' => $v['optional_feature_ids'] ?? [],
            'limits' => $v['limits'] ?? [],
        ];

        if (! $withPlan) {
            return ['version' => $version];
        }

        return [
            'key' => $v['key'],
            'name' => $v['name'],
            'description' => $v['description'] ?? null,
            'target_business_types' => $v['target_business_types'] ?? [],
            'sort_order' => (int) ($v['sort_order'] ?? 0),
            'version' => $version,
        ];
    }

    private function toMinor(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) round(((float) $value) * 100);
    }
}
