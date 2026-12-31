<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Restaurant\Models\Receipt;
use App\Domain\Restaurant\Services\ReceiptService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Restaurant receipt rendering & authorised reprints (spec §29). Read/print is
 * gated on pos.payment; reprints are marked as copies by ReceiptService. Feature
 * gated on 'pos'; tenant from host.
 */
class ReceiptController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly ReceiptService $receipts,
    ) {}

    public function show(Receipt $receipt): View
    {
        $this->gate('pos.payment');

        return view('tenant.receipt', [
            'tenant' => $this->context->tenant(),
            'receipt' => $receipt,
            'r' => $receipt->payload,
            'isCopy' => $receipt->isCopy(),
        ]);
    }

    public function reprint(Receipt $receipt): RedirectResponse
    {
        $this->gate('pos.payment');
        $copy = $this->receipts->reprint($receipt); // tenant-scoped bind

        return redirect()->route('pos.receipts.show', $copy)->with('status', 'Reprint issued (marked as a copy).');
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        $this->quota->requireFeature($tenant, 'pos');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
