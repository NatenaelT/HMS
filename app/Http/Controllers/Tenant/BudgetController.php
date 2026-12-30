<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Budget\Exceptions\BudgetException;
use App\Domain\Budget\Models\Budget;
use App\Domain\Budget\Services\BudgetService;
use App\Domain\Commercial\QuotaService;
use App\Domain\Finance\Models\AccountingPeriod;
use App\Domain\Finance\Models\LedgerAccount;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Budget & cost-control console (registry module `budget_cost_control`). Gated
 * on the `budget_cost_control` entitlement; tenant-scoped and audited. Actuals
 * are read live from the GL, so the variance view reconciles to the books.
 */
class BudgetController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly BudgetService $service,
    ) {}

    public function index(): View
    {
        $this->gate('budget.view');

        $budgets = Budget::query()->with('period')->orderByDesc('id')->get();

        return view('tenant.budgets', [
            'tenant' => $this->context->tenant(),
            'budgets' => $budgets,
            'periods' => AccountingPeriod::query()->orderByDesc('start_date')->get(),
            'canManage' => $this->access->tenantAllows(Auth::user(), $this->context->tenant(), 'budget.manage'),
        ]);
    }

    public function show(Budget $budget): View
    {
        $this->gate('budget.view');

        return view('tenant.budget-detail', [
            'tenant' => $this->context->tenant(),
            'budget' => $budget->load('period'),
            'rows' => $this->service->varianceReport($budget),
            'totals' => $this->service->totals($budget),
            'accounts' => LedgerAccount::query()->where('is_active', true)->orderBy('code')->get(),
            'statuses' => Budget::STATUSES,
            'canManage' => $this->access->tenantAllows(Auth::user(), $this->context->tenant(), 'budget.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->gate('budget.manage');

        $data = $request->validate([
            'accounting_period_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $period = AccountingPeriod::query()->find($data['accounting_period_id']);
        abort_if($period === null, 404);

        $budget = $this->service->createBudget($period, $data['name'], $data['notes'] ?? null);

        return redirect()->route('budgets.show', $budget)->with('status', 'Budget created.');
    }

    public function storeLine(Request $request, Budget $budget): RedirectResponse
    {
        $this->gate('budget.manage');

        $data = $request->validate([
            'ledger_account_id' => ['required', 'integer'],
            'budgeted' => ['required', 'numeric', 'min:0', 'max:99999999'],
        ]);

        $account = LedgerAccount::query()->find($data['ledger_account_id']);
        abort_if($account === null, 404);

        try {
            $this->service->setLine($budget, $account, (int) round(((float) $data['budgeted']) * 100));
        } catch (BudgetException $e) {
            return back()->withErrors(['budget' => $e->getMessage()]);
        }

        return back()->with('status', 'Budget line saved.');
    }

    public function updateStatus(Request $request, Budget $budget): RedirectResponse
    {
        $this->gate('budget.manage');

        $data = $request->validate([
            'status' => ['required', Rule::in(Budget::STATUSES)],
        ]);

        try {
            $this->service->setStatus($budget, $data['status']);
        } catch (BudgetException $e) {
            return back()->withErrors(['budget' => $e->getMessage()]);
        }

        return back()->with('status', 'Budget status updated.');
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        $this->quota->requireFeature($tenant, 'budget_cost_control');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
