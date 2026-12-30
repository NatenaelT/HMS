<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Domain\Access\AccessManager;
use App\Domain\Access\Audit;
use App\Domain\Commercial\Models\Addon;
use App\Domain\Commercial\Models\CapacityMeter;
use App\Domain\Commercial\Models\Feature;
use App\Domain\Commercial\Models\Plan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Add-on catalogue admin (brief §10, §34 Products → Add-ons). Platform staff
 * create and manage monetizable add-ons priced in integer minor units, scoped to
 * packages and optionally linked to a capacity meter or module feature.
 */
class PlatformAddonController
{
    public function __construct(private readonly AccessManager $access) {}

    public function index(): View
    {
        $this->authorizeView();

        return view('platform.addons.index', [
            'addons' => Addon::with('plans')->orderBy('sort_order')->orderBy('name')->get(),
            'categories' => Addon::CATEGORIES,
            'canManage' => $this->canManage(),
        ]);
    }

    public function create(): View
    {
        $this->authorizeManage();

        return view('platform.addons.form', $this->formData(new Addon([
            'category' => 'staff',
            'billing_frequency' => 'monthly',
            'currency' => 'ETB',
            'default_quantity' => 1,
        ])));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeManage();

        $data = $this->validated($request, null);
        $addon = Addon::create($data['attributes']);
        $addon->plans()->sync($data['plan_ids']);

        Audit::record('platform.addon.created', null, 'addon', (string) $addon->id, null, ['code' => $addon->code]);

        return redirect()->route('platform.addons')->with('status', "Add-on “{$addon->name}” created.");
    }

    public function edit(Addon $addon): View
    {
        $this->authorizeManage();

        return view('platform.addons.form', $this->formData($addon));
    }

    public function update(Request $request, Addon $addon): RedirectResponse
    {
        $this->authorizeManage();

        $data = $this->validated($request, $addon);
        $addon->update($data['attributes']);
        $addon->plans()->sync($data['plan_ids']);

        Audit::record('platform.addon.updated', null, 'addon', (string) $addon->id, null, ['code' => $addon->code]);

        return redirect()->route('platform.addons')->with('status', "Add-on “{$addon->name}” updated.");
    }

    public function activate(Addon $addon): RedirectResponse
    {
        $this->authorizeManage();
        $addon->update(['is_active' => true]);
        Audit::record('platform.addon.activated', null, 'addon', (string) $addon->id);

        return back()->with('status', "“{$addon->name}” activated.");
    }

    public function deactivate(Addon $addon): RedirectResponse
    {
        $this->authorizeManage();
        $addon->update(['is_active' => false]);
        Audit::record('platform.addon.deactivated', null, 'addon', (string) $addon->id);

        return back()->with('status', "“{$addon->name}” deactivated.");
    }

    // --- helpers -----------------------------------------------------------

    private function authorizeView(): void
    {
        abort_unless($this->canManage() || $this->access->platformAllows(Auth::user(), 'platform.tenants.view'), 403);
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage(), 403);
    }

    private function canManage(): bool
    {
        return $this->access->platformAllows(Auth::user(), 'platform.plans.manage');
    }

    /** @return array{attributes: array<string,mixed>, plan_ids: array<int,int>} */
    private function validated(Request $request, ?Addon $addon): array
    {
        $codeRule = Rule::unique('addons', 'code');
        if ($addon !== null) {
            $codeRule = $codeRule->ignore($addon->id);
        }

        $v = $request->validate([
            'code' => ['required', 'string', 'max:64', 'regex:/^[a-z][a-z0-9_]*$/', $codeRule],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category' => ['required', Rule::in(array_keys(Addon::CATEGORIES))],
            'price' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'currency' => ['required', 'string', 'size:3'],
            'unit' => ['nullable', 'string', 'max:60'],
            'default_quantity' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'billing_frequency' => ['required', Rule::in(array_keys(Addon::BILLING_FREQUENCIES))],
            'feature_key' => ['nullable', 'string', Rule::exists('feature_catalog', 'key')],
            'capacity_meter_key' => ['nullable', 'string', Rule::exists('capacity_meters', 'key')],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'plan_ids' => ['nullable', 'array'],
            'plan_ids.*' => ['integer', Rule::exists('plans', 'id')],
        ]);

        return [
            'attributes' => [
                'code' => $v['code'],
                'name' => $v['name'],
                'description' => $v['description'] ?? null,
                'category' => $v['category'],
                'price_minor' => (int) round(((float) $v['price']) * 100),
                'currency' => strtoupper($v['currency']),
                'unit' => $v['unit'] ?? null,
                'default_quantity' => $v['default_quantity'] ?? 1,
                'billing_frequency' => $v['billing_frequency'],
                'feature_key' => $v['feature_key'] ?? null,
                'capacity_meter_key' => $v['capacity_meter_key'] ?? null,
                'sort_order' => $v['sort_order'] ?? 0,
            ],
            'plan_ids' => $v['plan_ids'] ?? [],
        ];
    }

    /** @return array<string, mixed> */
    private function formData(Addon $addon): array
    {
        return [
            'addon' => $addon,
            'categories' => Addon::CATEGORIES,
            'billingFrequencies' => Addon::BILLING_FREQUENCIES,
            'features' => Feature::orderBy('name')->get(),
            'meters' => CapacityMeter::orderBy('name')->get(),
            'plans' => Plan::orderBy('name')->get(),
            'selectedPlans' => $addon->exists ? $addon->plans->pluck('id')->all() : [],
        ];
    }
}
