<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Domain\Access\AccessManager;
use App\Domain\Access\Audit;
use App\Domain\Commercial\Models\Plan;
use App\Domain\Tenancy\Models\TenantProvisioning;
use App\Domain\Tenancy\TenantProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Guided, idempotent tenant provisioning (brief §12, §34 Tenants → Provisioning).
 * Records each run with a lifecycle state; retrying with the same idempotency key
 * never duplicates a tenant (AT-08). Failed runs can be retried from their saved
 * input (no secrets stored).
 */
class PlatformProvisioningController
{
    public function __construct(
        private readonly AccessManager $access,
        private readonly TenantProvisioner $provisioner,
    ) {}

    public function index(): View
    {
        $this->authorize();

        return view('platform.provisioning.index', [
            'runs' => TenantProvisioning::with('tenant')->latest()->limit(50)->get(),
            'steps' => TenantProvisioning::STEPS,
        ]);
    }

    public function create(): View
    {
        $this->authorize();

        return view('platform.provisioning.create', [
            'plans' => Plan::where('is_active', true)->with(['versions' => fn ($q) => $q->where('state', 'published')->orderByDesc('version')])->orderBy('name')->get(),
            'idempotencyKey' => (string) Str::uuid(),
            'steps' => TenantProvisioning::STEPS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize();

        $v = $request->validate([
            'idempotency_key' => ['required', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:160'],
            'slug' => ['nullable', 'string', 'max:63', 'regex:/^[a-z0-9-]*$/'],
            'legal_name' => ['nullable', 'string', 'max:160'],
            'plan_version_id' => ['nullable', 'integer', Rule::exists('plan_versions', 'id')],
            'owner_name' => ['nullable', 'string', 'max:120'],
            'owner_email' => ['nullable', 'email', 'max:160'],
            'default_locale' => ['nullable', Rule::in(['en', 'am'])],
            'timezone' => ['nullable', 'string', 'max:64'],
            'currency' => ['nullable', 'string', 'size:3'],
        ]);

        $record = $this->provisioner->provisionWithRecord(
            [
                'name' => $v['name'],
                'slug' => $v['slug'] ?? null,
                'legal_name' => $v['legal_name'] ?? null,
                'plan_version_id' => $v['plan_version_id'] ?? null,
                'owner_name' => $v['owner_name'] ?? null,
                'owner_email' => $v['owner_email'] ?? null,
                'default_locale' => $v['default_locale'] ?? 'en',
                'timezone' => $v['timezone'] ?? 'Africa/Addis_Ababa',
                'currency' => $v['currency'] ?? 'ETB',
            ],
            $v['idempotency_key'],
            Auth::id(),
        );

        Audit::record('platform.provisioning.'.$record->state, null, 'tenant_provisioning', (string) $record->id, null, [
            'slug' => $record->slug,
        ]);

        return $record->isComplete()
            ? redirect()->route('platform.provisioning')->with('status', "Provisioned “{$record->business_name}”.")
            : redirect()->route('platform.provisioning')->with('status', "Provisioning “{$record->business_name}” needs attention: {$record->error}");
    }

    public function retry(TenantProvisioning $provisioning): RedirectResponse
    {
        $this->authorize();

        if ($provisioning->isComplete()) {
            return redirect()->route('platform.provisioning')->with('status', 'Already provisioned.');
        }

        $this->provisioner->provisionWithRecord(
            (array) ($provisioning->payload ?? ['name' => $provisioning->business_name]),
            $provisioning->source_key,
            Auth::id(),
        );

        return redirect()->route('platform.provisioning')->with('status', 'Retry attempted.');
    }

    private function authorize(): void
    {
        abort_unless($this->access->platformAllows(Auth::user(), 'platform.tenants.manage'), 403);
    }
}
