<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\Models\PlanVersion;
use App\Domain\Sales\Exceptions\SalesException;
use App\Domain\Sales\Models\Lead;
use App\Domain\Sales\Models\Opportunity;
use App\Domain\Sales\Models\Quotation;
use App\Domain\Sales\SalesPipelineService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Betanor sales CRM console (spec §27, §28): manage leads, run the opportunity
 * pipeline, build quotations and contracts, and convert won deals into live
 * tenants. Permission-gated: platform.sales.view / platform.sales.manage.
 */
class PlatformSalesController
{
    public function __construct(
        private readonly AccessManager $access,
        private readonly SalesPipelineService $pipeline,
    ) {}

    public function index(): View
    {
        $this->authorize('platform.sales.view');

        return view('platform.sales.index', [
            'leads' => Lead::withCount('opportunities')->latest()->limit(50)->get(),
            'opportunities' => Opportunity::with('lead', 'tenant')->whereNotIn('stage', ['lost'])->latest()->get(),
            'stages' => Opportunity::STAGES,
            'canManage' => $this->access->platformAllows(Auth::user(), 'platform.sales.manage'),
        ]);
    }

    public function show(Opportunity $opportunity): View
    {
        $this->authorize('platform.sales.view');
        $opportunity->load('lead', 'tenant', 'planVersion.plan', 'quotations', 'contracts');

        return view('platform.sales.opportunity', [
            'opportunity' => $opportunity,
            'planVersions' => PlanVersion::where('state', 'published')->with('plan')->get(),
            'canManage' => $this->access->platformAllows(Auth::user(), 'platform.sales.manage'),
        ]);
    }

    public function storeLead(Request $request): RedirectResponse
    {
        $this->authorize('platform.sales.manage');
        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:160'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'industry' => ['nullable', 'string', 'max:60'],
            'source' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->pipeline->createLead($data + ['owner_id' => Auth::id()]);

        return back()->with('status', 'Lead captured.');
    }

    public function qualifyLead(Lead $lead): RedirectResponse
    {
        $this->authorize('platform.sales.manage');
        $this->guard(fn () => $this->pipeline->qualifyLead($lead));

        return back()->with('status', 'Lead qualified.');
    }

    public function openOpportunity(Request $request, Lead $lead): RedirectResponse
    {
        $this->authorize('platform.sales.manage');
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:160'],
            'estimated_value_minor' => ['nullable', 'integer', 'min:0'],
            'plan_version_id' => ['nullable', 'integer', Rule::exists('plan_versions', 'id')],
        ]);

        $this->guard(fn () => $this->pipeline->openOpportunity($lead, $data + ['owner_id' => Auth::id()]));

        return back()->with('status', 'Opportunity opened.');
    }

    public function advance(Request $request, Opportunity $opportunity): RedirectResponse
    {
        $this->authorize('platform.sales.manage');
        $data = $request->validate([
            'stage' => ['required', Rule::in(Opportunity::STAGES)],
            'lost_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $this->guard(function () use ($opportunity, $data) {
            $data['stage'] === 'lost'
                ? $this->pipeline->markLost($opportunity, $data['lost_reason'] ?? null)
                : $this->pipeline->advanceStage($opportunity, $data['stage']);
        });

        return back()->with('status', 'Opportunity updated.');
    }

    public function storeQuotation(Request $request, Opportunity $opportunity): RedirectResponse
    {
        $this->authorize('platform.sales.manage');
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.label' => ['required', 'string', 'max:160'],
            'items.*.quantity' => ['nullable', 'integer', 'min:1'],
            'items.*.unit_minor' => ['required', 'integer', 'min:0'],
            'discount_minor' => ['nullable', 'integer', 'min:0'],
            'valid_until' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->guard(fn () => $this->pipeline->createQuotation(
            $opportunity,
            array_values($data['items']),
            (int) ($data['discount_minor'] ?? 0),
            $data['valid_until'] ?? null,
            $data['notes'] ?? null,
        ));

        return back()->with('status', 'Quotation created.');
    }

    public function sendQuotation(Quotation $quotation): RedirectResponse
    {
        $this->authorize('platform.sales.manage');
        $this->guard(fn () => $this->pipeline->sendQuotation($quotation));

        return back()->with('status', 'Quotation sent.');
    }

    public function decideQuotation(Request $request, Quotation $quotation): RedirectResponse
    {
        $this->authorize('platform.sales.manage');
        $data = $request->validate(['accepted' => ['required', 'boolean']]);
        $this->guard(fn () => $this->pipeline->decideQuotation($quotation, (bool) $data['accepted']));

        return back()->with('status', 'Quotation decision recorded.');
    }

    public function convert(Request $request, Opportunity $opportunity): RedirectResponse
    {
        $this->authorize('platform.sales.manage');
        $data = $request->validate([
            'slug' => ['nullable', 'string', 'max:63', 'regex:/^[a-z0-9-]*$/'],
            'owner_name' => ['nullable', 'string', 'max:120'],
            'owner_email' => ['nullable', 'email', 'max:160'],
        ]);

        try {
            $tenant = $this->pipeline->convertToTenant($opportunity, array_filter($data), Auth::id());
        } catch (SalesException $e) {
            return back()->withErrors(['convert' => $e->getMessage()]);
        }

        return back()->with('status', "Converted to tenant “{$tenant->name}”.");
    }

    /** Run a pipeline step, turning a domain rule violation into a redirect-back error. */
    private function guard(callable $fn): void
    {
        try {
            $fn();
        } catch (SalesException $e) {
            throw ValidationException::withMessages(['sales' => $e->getMessage()]);
        }
    }

    private function authorize(string $permission): void
    {
        abort_unless($this->access->platformAllows(Auth::user(), $permission), 403);
    }
}
