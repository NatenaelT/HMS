<?php

declare(strict_types=1);

namespace App\Http\Controllers\Dev;

use App\Domain\Billing\Gateways\ChapaSimulatorGateway;
use App\Domain\Billing\SubscriptionBilling;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Local-only screens that stand in for Chapa's hosted checkout. This NEVER
 * contacts Chapa and NEVER moves real money. Pressing "pay" posts a correctly
 * signed simulated webhook to the real webhook pipeline so the whole flow can
 * be demonstrated offline (Master Prompt §4/§8, BIL-08).
 */
class SimulatorController
{
    public function checkout(Request $request): View
    {
        abort_if(app()->environment('production'), 404);

        return view('dev.simulator', ['txRef' => (string) $request->query('tx_ref', '')]);
    }

    public function pay(Request $request, ChapaSimulatorGateway $gateway, SubscriptionBilling $billing): RedirectResponse
    {
        abort_if(app()->environment('production'), 404);

        $txRef = (string) $request->input('tx_ref');
        $body = json_encode(['tx_ref' => $txRef, 'event_id' => 'sim-'.$txRef, 'status' => 'success']);
        $signature = $gateway->sign($body);

        $billing->ingestWebhook($body, $signature);

        return redirect()->route('home')->with('status', 'SIMULATED payment completed for '.$txRef);
    }
}
