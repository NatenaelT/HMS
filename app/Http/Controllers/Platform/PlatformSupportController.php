<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Domain\Access\AccessManager;
use App\Domain\Support\Exceptions\SupportException;
use App\Domain\Support\Models\SupportTicket;
use App\Domain\Support\SupportTicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Platform support desk (spec §29): triage tickets across all tenants, reply
 * (with optional internal notes), assign, resolve and close. Cross-tenant reads
 * are explicit and audited; every write runs inside the ticket's tenant context.
 */
class PlatformSupportController
{
    public function __construct(
        private readonly AccessManager $access,
        private readonly SupportTicketService $service,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('platform.support.view');

        $query = SupportTicket::acrossTenants()->with('tenant', 'assignee')->latest();
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return view('platform.support.index', [
            'tickets' => $query->limit(100)->get(),
            'statuses' => SupportTicket::STATUSES,
            'canManage' => $this->access->platformAllows(Auth::user(), 'platform.support.manage'),
        ]);
    }

    public function show(int $ticket): View
    {
        $this->authorize('platform.support.view');
        $model = SupportTicket::acrossTenants()->with('tenant', 'requester', 'assignee', 'messages.author')->findOrFail($ticket);

        return view('platform.support.show', [
            'ticket' => $model,
            'messages' => $model->messages->sortBy('id'),   // platform sees internal notes too
            'canManage' => $this->access->platformAllows(Auth::user(), 'platform.support.manage'),
        ]);
    }

    public function reply(Request $request, int $ticket): RedirectResponse
    {
        $this->authorize('platform.support.manage');
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'internal' => ['nullable', 'boolean'],
        ]);
        $model = SupportTicket::acrossTenants()->findOrFail($ticket);

        try {
            $this->service->reply($model->tenant, $model, Auth::user(), $data['body'], 'platform', (bool) ($data['internal'] ?? false));
        } catch (SupportException $e) {
            return back()->withErrors(['body' => $e->getMessage()]);
        }

        return back()->with('status', 'Reply posted.');
    }

    public function assign(int $ticket): RedirectResponse
    {
        $this->authorize('platform.support.manage');
        $model = SupportTicket::acrossTenants()->findOrFail($ticket);
        $this->service->assign($model->tenant, $model, Auth::user());

        return back()->with('status', 'Assigned to you.');
    }

    public function resolve(int $ticket): RedirectResponse
    {
        $this->authorize('platform.support.manage');
        $model = SupportTicket::acrossTenants()->findOrFail($ticket);

        try {
            $this->service->resolve($model->tenant, $model);
        } catch (SupportException $e) {
            return back()->withErrors(['resolve' => $e->getMessage()]);
        }

        return back()->with('status', 'Ticket resolved.');
    }

    public function close(int $ticket): RedirectResponse
    {
        $this->authorize('platform.support.manage');
        $model = SupportTicket::acrossTenants()->findOrFail($ticket);
        $this->service->close($model->tenant, $model);

        return back()->with('status', 'Ticket closed.');
    }

    private function authorize(string $permission): void
    {
        abort_unless($this->access->platformAllows(Auth::user(), $permission), 403);
    }
}
