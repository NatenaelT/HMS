<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Restaurant\Models\KitchenTicket;
use App\Domain\Restaurant\Services\KitchenService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use RuntimeException;

/**
 * Kitchen Display (KDS-01/02). Shows live tickets and advances them through the
 * fixed flow. Feature-gated on the 'kds' entitlement and 'kds.operate'.
 */
class KdsController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly KitchenService $kitchen,
    ) {}

    public function board(): View
    {
        $this->gate();

        $tickets = KitchenTicket::query()
            ->whereNotIn('status', ['served'])
            ->with('lines.orderLine', 'order')
            ->orderBy('routed_at')
            ->get();

        return view('tenant.kds', ['tenant' => $this->context->tenant(), 'tickets' => $tickets]);
    }

    public function advance(Request $request, KitchenTicket $ticket): RedirectResponse
    {
        $this->gate();
        $data = $request->validate(['to' => ['required', 'in:accepted,preparing,ready,served']]);

        try {
            $this->kitchen->advance($ticket, $data['to']);
        } catch (RuntimeException $e) {
            abort(422, $e->getMessage());
        }

        return back()->with('status', "Ticket #{$ticket->id} → {$data['to']}.");
    }

    private function gate(): void
    {
        $tenant = $this->context->tenant();
        $this->quota->requireFeature($tenant, 'kds');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, 'kds.operate'), 403);
    }
}
