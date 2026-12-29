<?php

declare(strict_types=1);

namespace App\Domain\Finance\Services;

use App\Domain\Finance\Models\AccountingPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * Reporting periods (FIN-06): define months, lock to stop backdated postings,
 * and reopen only with a recorded reason and actor for audit.
 */
class PeriodService
{
    public function ensureMonth(Carbon $anyDateInMonth): AccountingPeriod
    {
        $start = $anyDateInMonth->copy()->startOfMonth();
        $end = $anyDateInMonth->copy()->endOfMonth();

        return AccountingPeriod::firstOrCreate(
            ['label' => $start->format('Y-m')],
            ['start_date' => $start->toDateString(), 'end_date' => $end->toDateString(), 'status' => 'open'],
        );
    }

    public function lock(AccountingPeriod $period, string $reason): AccountingPeriod
    {
        $period->update(['status' => 'locked', 'reason' => $reason, 'locked_at' => now()]);

        return $period;
    }

    public function reopen(AccountingPeriod $period, string $reason): AccountingPeriod
    {
        // Exceptional reopen with reason + actor (FIN-06); audited via the audit log.
        $period->update(['status' => 'open', 'reason' => $reason.' (reopened by user '.(Auth::id() ?? 'system').')', 'locked_at' => null]);

        return $period;
    }
}
