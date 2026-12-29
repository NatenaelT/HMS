<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Billing\SubscriptionBilling;
use Illuminate\Console\Command;

/**
 * Recovers missed Chapa callbacks by re-verifying pending attempts within a TTL
 * (BIL-06, §8.8 "Chapa reconciliation every 5 minutes"). Idempotent: re-verified
 * payments never extend entitlement twice.
 */
class ReconcileBillingCommand extends Command
{
    protected $signature = 'betanor:reconcile-billing {--ttl=720 : Only reconsider attempts newer than this many minutes}';

    protected $description = 'Verify pending subscription payment attempts and activate verified ones.';

    public function handle(SubscriptionBilling $billing): int
    {
        $recovered = $billing->reconcilePending((int) $this->option('ttl'));

        $this->info("Billing reconciliation complete. Activations recovered: {$recovered}.");

        return self::SUCCESS;
    }
}
