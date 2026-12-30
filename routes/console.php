<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

/*
 * Single per-minute cron (HST-03): "* * * * * php artisan schedule:run".
 * All work is bounded and overlap-protected so it is safe on shared hosting;
 * no long-running daemon is required.
 */

// Heartbeat every minute so a missing cron is detectable (HST-05).
Schedule::command('betanor:heartbeat')
    ->everyMinute()
    ->withoutOverlapping();

// Recover missed Chapa callbacks every five minutes (§8.8).
Schedule::command('betanor:reconcile-billing')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Release expired reservation holds every five minutes (PMS-05).
Schedule::command('betanor:expire-holds')
    ->everyFiveMinutes()
    ->withoutOverlapping();

// Daily subscription lifecycle automation: expiry, grace policy, renewal
// reminders (spec §17/§18/§34). Idempotent + overlap-protected.
Schedule::command('betanor:subscription-maintenance')
    ->dailyAt('02:00')
    ->withoutOverlapping();
