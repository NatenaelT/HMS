<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Commercial\PlanChangeService;
use App\Domain\Commercial\SubscriptionMaintenanceService;
use Illuminate\Console\Command;

/**
 * Daily subscription lifecycle automation (spec §17/§18/§34): expire trials,
 * apply grace/expiration policies and send renewal reminders. Idempotent and
 * overlap-protected so it is safe on shared cron.
 */
class SubscriptionMaintenanceCommand extends Command
{
    protected $signature = 'betanor:subscription-maintenance';

    protected $description = 'Expire due trials/subscriptions, apply grace policies and send renewal reminders.';

    public function handle(SubscriptionMaintenanceService $service, PlanChangeService $planChanges): int
    {
        $swept = $service->sweepDue();
        $reminders = $service->generateRenewalReminders();
        $downgrades = $planChanges->applyDue();

        $this->info(sprintf(
            'Maintenance complete. To grace: %d, expired: %d, trials expired: %d, reminders sent: %d, scheduled changes applied: %d.',
            $swept['to_grace'],
            $swept['to_expired'],
            $swept['trials_expired'],
            $reminders,
            $downgrades,
        ));

        return self::SUCCESS;
    }
}
