<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Domain\Access\AccessManager;
use App\Domain\Access\Models\AuditEvent;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Platform audit log viewer (brief §29, §34 Monitoring → Audit Logs). Read-only;
 * records are append-only and cannot be edited or deleted by anyone. Filterable
 * by action, actor, tenant and date range.
 */
class PlatformAuditController
{
    public function __construct(private readonly AccessManager $access) {}

    public function index(Request $request): View
    {
        abort_unless($this->access->platformAllows(Auth::user(), 'platform.audit.view'), 403);

        $events = AuditEvent::query()
            ->with(['actor'])
            ->when($request->filled('action'), fn ($q) => $q->where('action', 'like', '%'.$request->string('action').'%'))
            ->when($request->filled('resource_type'), fn ($q) => $q->where('resource_type', $request->string('resource_type')))
            ->when($request->filled('tenant_id'), fn ($q) => $q->where('tenant_id', $request->integer('tenant_id')))
            ->when($request->filled('from'), fn ($q) => $q->where('occurred_at', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($q) => $q->where('occurred_at', '<=', $request->date('to')->endOfDay()))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        return view('platform.audit', [
            'events' => $events,
            'tenants' => Tenant::orderBy('name')->get(['id', 'name']),
            'actions' => $this->distinctActions(),
            'filters' => $request->only(['action', 'resource_type', 'tenant_id', 'from', 'to']),
        ]);
    }

    /** @return array<int, string> */
    private function distinctActions(): array
    {
        return AuditEvent::query()->distinct()->orderBy('action')->pluck('action')->all();
    }
}
