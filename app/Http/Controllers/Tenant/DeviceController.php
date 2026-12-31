<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Sync\Exceptions\SyncException;
use App\Domain\Sync\Models\PosDevice;
use App\Domain\Sync\Services\DeviceService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Device registry console (spec §47–51, cloud side). Gated on the `pos`
 * entitlement and `restaurant.devices.manage`. Manages enrollment, revocation
 * and entitlement leases for POS / edge devices. The on-premise edge binary and
 * physical-hardware acceptance are a separate device-dependent effort.
 */
class DeviceController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly DeviceService $service,
    ) {}

    public function index(): View
    {
        $this->gate('restaurant.devices.manage');

        return view('tenant.devices', [
            'tenant' => $this->context->tenant(),
            'devices' => PosDevice::query()->orderByDesc('id')->get(),
            'types' => PosDevice::TYPES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->gate('restaurant.devices.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(PosDevice::TYPES)],
            'outlet_id' => ['nullable', 'integer'],
        ]);

        try {
            $device = $this->service->enroll($this->context->tenant(), $data);
        } catch (SyncException $e) {
            return back()->withErrors(['device' => $e->getMessage()]);
        }

        // Token is shown once, immediately after enrollment, for edge pairing.
        return back()->with('status', 'Device enrolled. Pairing token: '.$device->enrollment_token);
    }

    public function revoke(PosDevice $device): RedirectResponse
    {
        $this->gate('restaurant.devices.manage');
        $this->authorizeDevice($device);

        $this->service->revoke($device);

        return back()->with('status', 'Device revoked.');
    }

    public function lease(PosDevice $device): RedirectResponse
    {
        $this->gate('restaurant.devices.manage');
        $this->authorizeDevice($device);

        try {
            $lease = $this->service->issueLease($device);
        } catch (SyncException $e) {
            return back()->withErrors(['device' => $e->getMessage()]);
        }

        return back()->with('status', 'Lease issued, valid until '.$lease['expires_at'].'.');
    }

    private function authorizeDevice(PosDevice $device): void
    {
        // Composite tenant scope already filters, but fail closed explicitly.
        abort_unless($device->tenant_id === $this->context->tenant()?->id, 404);
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        $this->quota->requireFeature($tenant, 'pos');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
