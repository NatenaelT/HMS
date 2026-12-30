<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Support\Exceptions\SupportException;
use App\Domain\Support\Models\SupportTicket;
use App\Domain\Support\SupportTicketService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Tenant-side support centre (spec §29): open tickets, follow the conversation
 * (internal notes hidden), reply and rate resolutions. Permission-gated (support.*).
 */
class SupportController
{
    public function __construct(
        private readonly AccessManager $access,
        private readonly TenantContext $context,
        private readonly SupportTicketService $service,
    ) {}

    public function index(): View
    {
        $this->authorize('support.view');

        return view('tenant.support.index', [
            'tickets' => SupportTicket::with('assignee')->latest()->get(),
            'canManage' => $this->access->tenantAllows(Auth::user(), $this->context->tenant(), 'support.manage'),
            'priorities' => SupportTicket::PRIORITIES,
            'categories' => SupportTicket::CATEGORIES,
        ]);
    }

    public function show(SupportTicket $ticket): View
    {
        $this->authorize('support.view');

        // Tenants never see platform internal notes.
        $messages = $ticket->messages()->where('is_internal', false)->oldest()->get();

        return view('tenant.support.show', [
            'ticket' => $ticket,
            'messages' => $messages,
            'canManage' => $this->access->tenantAllows(Auth::user(), $this->context->tenant(), 'support.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('support.manage');
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:160'],
            'category' => ['nullable', Rule::in(SupportTicket::CATEGORIES)],
            'priority' => ['nullable', Rule::in(SupportTicket::PRIORITIES)],
            'description' => ['required', 'string', 'max:5000'],
        ]);

        $ticket = $this->service->open($this->context->tenant(), Auth::user(), $data);

        return redirect()->route('support.show', $ticket)->with('status', 'Ticket '.$ticket->reference.' opened.');
    }

    public function reply(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $this->authorize('support.manage');
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        try {
            $this->service->reply($this->context->tenant(), $ticket, Auth::user(), $data['body'], 'tenant');
        } catch (SupportException $e) {
            return back()->withErrors(['body' => $e->getMessage()]);
        }

        return back()->with('status', 'Reply sent.');
    }

    public function rate(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $this->authorize('support.manage');
        $data = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->service->rate($this->context->tenant(), $ticket, (int) $data['rating'], $data['comment'] ?? null);
        } catch (SupportException $e) {
            return back()->withErrors(['rating' => $e->getMessage()]);
        }

        return back()->with('status', 'Thanks for your feedback.');
    }

    private function authorize(string $permission): void
    {
        abort_unless(
            $this->access->tenantAllows(Auth::user(), $this->context->tenant(), $permission),
            403
        );
    }
}
