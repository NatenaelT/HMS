<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Registry\CustomDomainService;
use App\Domain\Registry\Exceptions\DomainException;
use App\Domain\Registry\Models\Domain;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Tenant-admin custom-domain console: request pointing your own domain at your
 * site and watch its request -> DNS -> TLS -> active progress, with the exact
 * DNS records to create. Permission-gated on domains.manage and scoped to the
 * acting tenant only — a tenant can only ever see or request its own domains.
 */
class DomainController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly CustomDomainService $domains,
    ) {}

    public function index(): View
    {
        $tenant = $this->authorize();

        $list = Domain::query()
            ->where('tenant_id', $tenant->id)
            ->where('is_custom', true)
            ->orderByDesc('id')
            ->get();

        return view('tenant.domains', [
            'tenant' => $tenant,
            'domains' => $list,
            'instructions' => $list->mapWithKeys(fn (Domain $d) => [$d->id => $this->domains->operatorInstructions($d)]),
            'rootDomain' => config('betanor.root_domain'),
        ]);
    }

    public function request(Request $request): RedirectResponse
    {
        $tenant = $this->authorize();

        $data = $request->validate(['host' => ['required', 'string', 'max:253']]);

        try {
            $this->domains->request($tenant, $data['host'], Auth::id());
        } catch (DomainException $e) {
            return back()->withErrors(['host' => $e->getMessage()])->withInput();
        }

        return redirect()->route('domains.index')
            ->with('status', 'Domain requested. Create the DNS records shown below; the platform team verifies and activates it.');
    }

    private function authorize()
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, 'domains.manage'), 403);

        return $tenant;
    }
}
