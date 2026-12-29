<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Domain\Access\AccessManager;
use App\Domain\Registry\CustomDomainService;
use App\Domain\Registry\Exceptions\DomainException;
use App\Domain\Registry\Models\Domain;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Platform control-plane for custom domains across all tenants: walk a requested
 * domain through DNS -> TLS -> active (or fail / retire it). Platform-staff only
 * (platform.domains.manage). Real DNS/TLS is operated out of band; this records
 * the verified state so the host resolver can start trusting the domain.
 */
class PlatformDomainController
{
    public function __construct(
        private readonly AccessManager $access,
        private readonly CustomDomainService $domains,
    ) {}

    public function index(): View
    {
        $this->authorize();

        return view('platform.domains', [
            'domains' => Domain::query()
                ->where('is_custom', true)
                ->with('tenant')
                ->orderByRaw("FIELD(status,'requested','dns_pending','tls_pending','active','failed','retired')")
                ->orderByDesc('id')
                ->get(),
            'instructionsFor' => fn (Domain $d) => $this->domains->operatorInstructions($d),
        ]);
    }

    public function transition(Request $request, Domain $domain): RedirectResponse
    {
        $this->authorize();

        $data = $request->validate([
            'to' => ['required', 'string'],
            'error' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->domains->transition($domain, $data['to'], $data['error'] ?? null);
        } catch (DomainException $e) {
            return back()->withErrors(['domain' => $e->getMessage()]);
        }

        return redirect()->route('platform.domains')->with('status', "{$domain->host} → {$data['to']}.");
    }

    private function authorize(): void
    {
        abort_unless($this->access->platformAllows(Auth::user(), 'platform.domains.manage'), 403);
    }
}
