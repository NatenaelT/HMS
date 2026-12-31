<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Restaurant\Services\RestaurantReportService;
use App\Support\Tenancy\TenantContext;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Restaurant management reports (spec §52/§53). Feature-gated on 'pos',
 * permission-gated on analytics.view; tenant from host. Supports a date range
 * and CSV export of the sales-by-product report.
 */
class RestaurantReportController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly RestaurantReportService $reports,
    ) {}

    public function index(Request $request): View
    {
        $this->gate();
        [$from, $to] = $this->range($request);

        return view('tenant.restaurant-reports', [
            'tenant' => $this->context->tenant(),
            'from' => $from,
            'to' => $to,
            'summary' => $this->reports->salesSummary($from, $to),
            'byProduct' => $this->reports->salesByProduct($from, $to),
            'byChannel' => $this->reports->salesByChannel($from, $to),
            'paymentMix' => $this->reports->paymentMix($from, $to),
            'discountsRefunds' => $this->reports->discountsAndRefunds($from, $to),
            'delivery' => $this->reports->deliverySummary($from, $to),
        ]);
    }

    public function exportProducts(Request $request): StreamedResponse
    {
        $this->gate();
        [$from, $to] = $this->range($request);
        $rows = $this->reports->salesByProduct($from, $to);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Product', 'Quantity', 'Revenue']);
            foreach ($rows as $r) {
                fputcsv($out, [$r['name'], $r['quantity'], number_format($r['revenue_minor'] / 100, 2, '.', '')]);
            }
            fclose($out);
        }, 'sales-by-product.csv', ['Content-Type' => 'text/csv']);
    }

    /** @return array{0:Carbon,1:Carbon} */
    private function range(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);
        $from = isset($data['from']) ? Carbon::parse($data['from'])->startOfDay() : Carbon::now()->subDays(30)->startOfDay();
        $to = isset($data['to']) ? Carbon::parse($data['to'])->endOfDay() : Carbon::now()->endOfDay();

        return [$from, $to];
    }

    private function gate(): void
    {
        $tenant = $this->context->tenant();
        $this->quota->requireFeature($tenant, 'pos');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, 'analytics.view'), 403);
    }
}
