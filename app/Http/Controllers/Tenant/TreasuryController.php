<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Treasury\Exceptions\TreasuryException;
use App\Domain\Treasury\Models\TreasuryAccount;
use App\Domain\Treasury\Models\TreasuryTransaction;
use App\Domain\Treasury\Services\TreasuryService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Cash & treasury console (registry module `cash_treasury`). Gated on the
 * `cash_treasury` entitlement; tenant-scoped and audited.
 */
class TreasuryController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly TreasuryService $service,
    ) {}

    public function index(): View
    {
        $this->gate('treasury.view');

        $accounts = TreasuryAccount::query()->orderBy('name')->get();

        return view('tenant.treasury', [
            'tenant' => $this->context->tenant(),
            'accounts' => $accounts,
            'totalMinor' => $accounts->sum(fn ($a) => $a->balanceMinor()),
            'recent' => TreasuryTransaction::query()->with('account')->orderByDesc('id')->take(50)->get(),
            'types' => TreasuryAccount::TYPES,
            'categories' => TreasuryTransaction::CATEGORIES,
            'canManage' => $this->access->tenantAllows(Auth::user(), $this->context->tenant(), 'treasury.manage'),
        ]);
    }

    public function storeAccount(Request $request): RedirectResponse
    {
        $this->gate('treasury.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'type' => ['required', Rule::in(TreasuryAccount::TYPES)],
            'reference' => ['nullable', 'string', 'max:160'],
            'opening_balance' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ]);

        $this->service->openAccount([
            'name' => $data['name'],
            'type' => $data['type'],
            'reference' => $data['reference'] ?? null,
            'opening_balance_minor' => isset($data['opening_balance']) && $data['opening_balance'] !== null && $data['opening_balance'] !== ''
                ? (int) round(((float) $data['opening_balance']) * 100)
                : 0,
        ]);

        return back()->with('status', 'Account opened.');
    }

    public function storeTransaction(Request $request, TreasuryAccount $account): RedirectResponse
    {
        $this->gate('treasury.manage');

        $data = $request->validate([
            'direction' => ['required', Rule::in(TreasuryTransaction::DIRECTIONS)],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'category' => ['required', Rule::in(TreasuryTransaction::CATEGORIES)],
            'reference' => ['nullable', 'string', 'max:160'],
            'occurred_on' => ['required', 'date'],
        ]);

        try {
            $this->service->recordTransaction($account, [
                'direction' => $data['direction'],
                'amount_minor' => (int) round(((float) $data['amount']) * 100),
                'category' => $data['category'],
                'reference' => $data['reference'] ?? null,
                'occurred_on' => $data['occurred_on'],
            ]);
        } catch (TreasuryException $e) {
            return back()->withErrors(['treasury' => $e->getMessage()]);
        }

        return back()->with('status', 'Transaction recorded.');
    }

    public function transfer(Request $request): RedirectResponse
    {
        $this->gate('treasury.manage');

        $data = $request->validate([
            'from_id' => ['required', 'integer'],
            'to_id' => ['required', 'integer', 'different:from_id'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'occurred_on' => ['required', 'date'],
            'reference' => ['nullable', 'string', 'max:160'],
        ]);

        $from = TreasuryAccount::query()->find($data['from_id']);
        $to = TreasuryAccount::query()->find($data['to_id']);
        abort_if($from === null || $to === null, 404);

        try {
            $this->service->transfer($from, $to, (int) round(((float) $data['amount']) * 100), $data['occurred_on'], $data['reference'] ?? null);
        } catch (TreasuryException $e) {
            return back()->withErrors(['treasury' => $e->getMessage()]);
        }

        return back()->with('status', 'Transfer recorded.');
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        $this->quota->requireFeature($tenant, 'cash_treasury');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
