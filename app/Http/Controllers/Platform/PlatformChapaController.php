<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Domain\Access\AccessManager;
use App\Domain\Billing\Models\PaymentAttempt;
use App\Domain\Billing\Models\ProviderEvent;
use App\Domain\Billing\SubscriptionBilling;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Chapa payment-integration administration (spec §13).
 *
 * Shows integration status, environment, MASKED credential identifiers (never the
 * full secret), verified/failed transactions and webhook events, and allows a
 * safe connectivity check and a reconciliation retry — all without processing
 * real money. Credentials are read from the environment only and never rendered.
 */
class PlatformChapaController
{
    public function __construct(
        private readonly AccessManager $access,
        private readonly SubscriptionBilling $billing,
    ) {}

    public function index(): View
    {
        abort_unless($this->access->platformAllows(Auth::user(), 'billing.view'), 403);

        $byStatus = PaymentAttempt::acrossTenants()
            ->selectRaw('status, COUNT(*) as c')
            ->groupBy('status')
            ->pluck('c', 'status');

        return view('platform.integrations.chapa', [
            'driver' => (string) config('betanor.chapa.driver', 'simulator'),
            'baseUrl' => (string) config('betanor.chapa.base_url'),
            'currency' => (string) config('betanor.chapa.currency', 'ETB'),
            'secretMasked' => $this->mask((string) config('betanor.chapa.secret_key')),
            'webhookConfigured' => config('betanor.chapa.webhook_secret') ? true : false,
            'statusCounts' => $byStatus,
            'recentAttempts' => PaymentAttempt::acrossTenants()->latest()->limit(10)->get(),
            'recentEvents' => ProviderEvent::query()->latest('received_at')->limit(10)->get(),
            'canManage' => $this->access->platformAllows(Auth::user(), 'billing.manage'),
        ]);
    }

    /** Safe connectivity check — reports configuration only; never moves money. */
    public function test(): RedirectResponse
    {
        abort_unless($this->access->platformAllows(Auth::user(), 'billing.manage'), 403);

        $driver = (string) config('betanor.chapa.driver', 'simulator');

        if ($driver === 'simulator') {
            return back()->with('status', 'Simulator driver active — no live Chapa call made. Checkout flows work end-to-end without real money.');
        }

        $hasSecret = (bool) config('betanor.chapa.secret_key');
        $hasWebhook = (bool) config('betanor.chapa.webhook_secret');

        $msg = $hasSecret && $hasWebhook
            ? "Chapa [{$driver}] is configured: secret key and webhook secret are present in the environment."
            : "Chapa [{$driver}] is MISSING credentials (secret key: ".($hasSecret ? 'set' : 'absent').', webhook secret: '.($hasWebhook ? 'set' : 'absent').').';

        return back()->with('status', $msg);
    }

    /** Retry reconciliation of pending payment attempts (idempotent). */
    public function retry(): RedirectResponse
    {
        abort_unless($this->access->platformAllows(Auth::user(), 'billing.manage'), 403);

        $recovered = $this->billing->reconcilePending();

        return back()->with('status', "Reconciliation run complete. Activations recovered: {$recovered}.");
    }

    /** Mask a secret to its last 4 characters; never reveal the full value. */
    private function mask(string $secret): ?string
    {
        if ($secret === '') {
            return null;
        }

        return '••••••••'.substr($secret, -4);
    }
}
