<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Vip\Exceptions\VipException;
use App\Domain\Vip\Models\VipGuest;
use App\Domain\Vip\Services\VipService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * VIP guest console (registry module `vip_guest`). Gated on the `vip_guest`
 * entitlement; tenant-scoped and audited.
 */
class VipController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly VipService $service,
    ) {}

    public function index(): View
    {
        $this->gate('vip.view');

        return view('tenant.vip', [
            'tenant' => $this->context->tenant(),
            'guests' => VipGuest::query()->with('notes')->orderByDesc('id')->get(),
            'tiers' => VipGuest::TIERS,
            'canManage' => $this->access->tenantAllows(Auth::user(), $this->context->tenant(), 'vip.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->gate('vip.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'tier' => ['required', Rule::in(VipGuest::TIERS)],
            'preferences' => ['nullable', 'string', 'max:1000'],
            'alert_on_arrival' => ['nullable', 'boolean'],
        ]);

        try {
            $this->service->createProfile([
                'name' => $data['name'],
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'tier' => $data['tier'],
                'preferences' => $data['preferences'] ?? null,
                'alert_on_arrival' => (bool) ($data['alert_on_arrival'] ?? false),
            ]);
        } catch (VipException $e) {
            return back()->withErrors(['vip' => $e->getMessage()]);
        }

        return back()->with('status', 'VIP profile created.');
    }

    public function setTier(Request $request, VipGuest $vipGuest): RedirectResponse
    {
        $this->gate('vip.manage');

        $data = $request->validate(['tier' => ['required', Rule::in(VipGuest::TIERS)]]);

        try {
            $this->service->setTier($vipGuest, $data['tier']);
        } catch (VipException $e) {
            return back()->withErrors(['vip' => $e->getMessage()]);
        }

        return back()->with('status', 'Tier updated.');
    }

    public function addNote(Request $request, VipGuest $vipGuest): RedirectResponse
    {
        $this->gate('vip.manage');

        $data = $request->validate(['body' => ['required', 'string', 'max:500']]);

        try {
            $this->service->addNote($vipGuest, $data['body'], Auth::user()?->name);
        } catch (VipException $e) {
            return back()->withErrors(['vip' => $e->getMessage()]);
        }

        return back()->with('status', 'Note added.');
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        $this->quota->requireFeature($tenant, 'vip_guest');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
