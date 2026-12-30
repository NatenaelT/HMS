<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Domain\Access\AccessManager;
use App\Domain\Access\Audit;
use App\Domain\Commercial\Models\Feature;
use App\Domain\Registry\Models\ErpModule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Central ERP Module Registry admin (brief §8, §34 "Products → Module Registry").
 * Lets platform admins register and configure modules without touching
 * subscription code. Entitlement stays feature-flag driven: `feature_key` links
 * a module to the flag a package grants.
 */
class PlatformModuleController
{
    public function __construct(
        private readonly AccessManager $access,
    ) {}

    public function index(Request $request): View
    {
        $this->authorizeView();

        $query = ErpModule::query()->with('dependencies')->orderBy('sort_order');

        if ($category = $request->string('category')->toString()) {
            $query->where('category', $category);
        }
        if ($release = $request->string('release')->toString()) {
            $query->where('release_status', $release);
        }
        if ($term = trim($request->string('q')->toString())) {
            $query->where(fn ($q) => $q
                ->where('name_en', 'like', "%{$term}%")
                ->orWhere('name_am', 'like', "%{$term}%")
                ->orWhere('code', 'like', "%{$term}%"));
        }

        $modules = $query->get();

        return view('platform.modules.index', [
            'groups' => $modules->groupBy('category'),
            'total' => ErpModule::count(),
            'implemented' => ErpModule::where('implementation_status', 'implemented')->count(),
            'commercial' => $modules->filter->isCommerciallyAvailable()->count(),
            'categories' => ErpModule::CATEGORIES,
            'releaseStatuses' => ErpModule::RELEASE_STATUSES,
            'filters' => [
                'category' => $request->string('category')->toString(),
                'release' => $request->string('release')->toString(),
                'q' => $term ?? '',
            ],
            'canManage' => $this->access->platformAllows(Auth::user(), 'platform.modules.manage'),
        ]);
    }

    public function create(): View
    {
        $this->authorizeManage();

        return view('platform.modules.form', $this->formData(new ErpModule([
            'category' => 'hotel_operations',
            'release_status' => 'planned',
            'implementation_status' => 'not_started',
            'availability_status' => 'unavailable',
            'currency' => 'ETB',
            'version' => '1.0',
        ])));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeManage();

        $data = $this->validated($request, null);
        $module = ErpModule::create($data['attributes']);
        $module->dependencies()->sync($data['dependencies']);

        Audit::record('platform.module.created', null, 'erp_module', (string) $module->id, null, [
            'code' => $module->code,
        ]);

        return redirect()
            ->route('platform.modules')
            ->with('status', "Module “{$module->name_en}” registered.");
    }

    public function edit(ErpModule $module): View
    {
        $this->authorizeManage();

        return view('platform.modules.form', $this->formData($module));
    }

    public function update(Request $request, ErpModule $module): RedirectResponse
    {
        $this->authorizeManage();

        $data = $this->validated($request, $module);
        $module->update($data['attributes']);
        $module->dependencies()->sync($data['dependencies']);

        Audit::record('platform.module.updated', null, 'erp_module', (string) $module->id, null, [
            'code' => $module->code,
        ]);

        return redirect()
            ->route('platform.modules')
            ->with('status', "Module “{$module->name_en}” updated.");
    }

    private function authorizeView(): void
    {
        abort_unless(
            $this->access->platformAllows(Auth::user(), 'platform.modules.view')
            || $this->access->platformAllows(Auth::user(), 'platform.modules.manage'),
            403,
        );
    }

    private function authorizeManage(): void
    {
        abort_unless($this->access->platformAllows(Auth::user(), 'platform.modules.manage'), 403);
    }

    /** @return array{attributes: array<string, mixed>, dependencies: array<int, int>} */
    private function validated(Request $request, ?ErpModule $module): array
    {
        $codeRule = Rule::unique('erp_modules', 'code');
        if ($module !== null) {
            $codeRule = $codeRule->ignore($module->id);
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:64', 'regex:/^[a-z][a-z0-9_]*$/', $codeRule],
            'category' => ['required', Rule::in(array_keys(ErpModule::CATEGORIES))],
            'name_en' => ['required', 'string', 'max:120'],
            'name_am' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'icon' => ['nullable', 'string', 'max:64'],
            'menu_position' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'version' => ['required', 'string', 'max:20'],
            'release_status' => ['required', Rule::in(array_keys(ErpModule::RELEASE_STATUSES))],
            'implementation_status' => ['required', Rule::in(array_keys(ErpModule::IMPLEMENTATION_STATUSES))],
            'availability_status' => ['required', Rule::in(['available', 'unavailable'])],
            'feature_key' => ['nullable', 'string', Rule::exists('feature_catalog', 'key')],
            'addon_price' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'currency' => ['required', 'string', 'size:3'],
            'permissions' => ['nullable', 'string', 'max:1000'],
            'dependencies' => ['nullable', 'array'],
            'dependencies.*' => ['integer', Rule::exists('erp_modules', 'id')],
        ]);

        // Add-on price captured in major units → integer minor units (no floats stored).
        $addonInput = $validated['addon_price'] ?? null;
        $addonMinor = $addonInput !== null && $addonInput !== ''
            ? (int) round(((float) $addonInput) * 100)
            : null;

        $permissions = collect(explode(',', (string) ($validated['permissions'] ?? '')))
            ->map(fn ($p) => Str::slug(trim($p), '_'))
            ->filter()
            ->unique()
            ->values()
            ->all();

        // A module cannot depend on itself.
        $dependencies = collect($validated['dependencies'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->reject(fn ($id) => $module !== null && $id === $module->id)
            ->unique()
            ->values()
            ->all();

        return [
            'attributes' => [
                'code' => $validated['code'],
                'category' => $validated['category'],
                'name_en' => $validated['name_en'],
                'name_am' => $validated['name_am'],
                'description' => $validated['description'] ?? null,
                'icon' => $validated['icon'] ?? null,
                'menu_position' => $validated['menu_position'] ?? 0,
                'version' => $validated['version'],
                'release_status' => $validated['release_status'],
                'implementation_status' => $validated['implementation_status'],
                'availability_status' => $validated['availability_status'],
                'feature_key' => $validated['feature_key'] ?? null,
                'addon_price_minor' => $addonMinor,
                'currency' => strtoupper($validated['currency']),
                'permissions' => $permissions ?: null,
                'sort_order' => $validated['menu_position'] ?? 0,
            ],
            'dependencies' => $dependencies,
        ];
    }

    /** @return array<string, mixed> */
    private function formData(ErpModule $module): array
    {
        return [
            'module' => $module,
            'categories' => ErpModule::CATEGORIES,
            'releaseStatuses' => ErpModule::RELEASE_STATUSES,
            'implementationStatuses' => ErpModule::IMPLEMENTATION_STATUSES,
            'features' => Feature::orderBy('name')->get(),
            'allModules' => ErpModule::query()
                ->when($module->exists, fn ($q) => $q->whereKeyNot($module->id))
                ->orderBy('name_en')
                ->get(),
            'selectedDependencies' => $module->exists
                ? $module->dependencies->pluck('id')->all()
                : [],
        ];
    }
}
