<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * AT-25 (smoke) / HST-03/05 — the scheduler heartbeat records a timestamp so a
 * missing cron can be detected.
 */
class SchedulerHeartbeatTest extends TestCase
{
    use RefreshDatabase;

    public function test_heartbeat_command_records_a_timestamp(): void
    {
        $key = (string) config('betanor.heartbeat_cache_key');
        Cache::forget($key);

        $this->artisan('betanor:heartbeat')->assertSuccessful();

        $this->assertNotNull(Cache::get($key));
    }

    public function test_reconcile_billing_command_runs(): void
    {
        $this->artisan('betanor:reconcile-billing')->assertSuccessful();
    }
}
