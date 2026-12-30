<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Tenancy\OnboardingService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Tenant onboarding wizard (brief §16): a guided, resumable first-run checklist
 * for the tenant owner. Steps link to the real consoles and are mostly detected
 * from live data; the rest can be marked done or skipped. Gated on
 * tenant.settings.manage and scoped to the acting tenant.
 */
class OnboardingController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly OnboardingService $onboarding,
    ) {}

    public function index(): View
    {
        $tenant = $this->authorize();

        return view('tenant.onboarding', [
            'tenant' => $tenant,
            'progress' => $this->onboarding->progress($tenant),
        ]);
    }

    public function step(Request $request): RedirectResponse
    {
        $tenant = $this->authorize();
        $data = $request->validate([
            'key' => ['required', 'string'],
            'state' => ['required', 'in:done,skipped,reset'],
        ]);

        $this->onboarding->markStep($tenant, $data['key'], $data['state']);

        return back()->with('status', 'Progress saved.');
    }

    public function dismiss(): RedirectResponse
    {
        $tenant = $this->authorize();
        $this->onboarding->dismiss($tenant);

        return redirect()->route('home')->with('status', 'You can reopen setup any time from the menu.');
    }

    private function authorize()
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, 'tenant.settings.manage'), 403);

        return $tenant;
    }
}
