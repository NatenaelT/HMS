<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\Reports\CommercialMetricsService;
use App\Domain\Commercial\Reports\FinancialReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Platform billing dashboard (spec §30) and financial reports (spec §32).
 * Read-only, reconciled to verified records. Permission-gated: billing.view to
 * see, billing.manage to export.
 */
class PlatformBillingDashboardController
{
    public function __construct(
        private readonly AccessManager $access,
        private readonly CommercialMetricsService $metrics,
        private readonly FinancialReportService $reports,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('billing.view');
        [$from, $to] = $this->window($request);

        return view('platform.billing.dashboard', [
            'metrics' => $this->metrics->dashboard($from, $to),
            'revenue' => $this->reports->revenue($from, $to),
            'outstanding' => $this->reports->outstanding(),
            'reconciliation' => $this->reports->reconciliation($from, $to),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'canExport' => $this->access->platformAllows(Auth::user(), 'billing.manage'),
        ]);
    }

    public function export(Request $request, string $report): Response
    {
        $this->authorize('billing.manage');
        [$from, $to] = $this->window($request);

        $rows = match ($report) {
            'revenue' => $this->reports->revenue($from, $to),
            'outstanding' => $this->reports->outstanding(),
            'reconciliation' => $this->reports->reconciliation($from, $to),
            default => abort(404),
        };

        $csv = $this->reports->toCsv($rows);
        $filename = "betanor-{$report}-{$from->toDateString()}-to-{$to->toDateString()}.csv";

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function window(Request $request): array
    {
        $to = $request->filled('to') ? CarbonImmutable::parse($request->query('to'))->endOfDay() : CarbonImmutable::now();
        $from = $request->filled('from') ? CarbonImmutable::parse($request->query('from'))->startOfDay() : $to->subMonth();

        return [$from, $to];
    }

    private function authorize(string $permission): void
    {
        abort_unless($this->access->platformAllows(Auth::user(), $permission), 403);
    }
}
