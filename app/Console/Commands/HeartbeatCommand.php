<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Scheduler heartbeat (HST-03/05). Records the last successful scheduler run so
 * a missing cron can be detected and alerted on. Bounded and idempotent.
 */
class HeartbeatCommand extends Command
{
    protected $signature = 'betanor:heartbeat';

    protected $description = 'Record a scheduler heartbeat timestamp.';

    public function handle(): int
    {
        $key = (string) config('betanor.heartbeat_cache_key', 'betanor:scheduler:heartbeat');
        Cache::put($key, now()->toIso8601String(), now()->addDay());

        $this->info('Heartbeat recorded at '.now()->toIso8601String());

        return self::SUCCESS;
    }
}
