<?php

declare(strict_types=1);

namespace App\Http\Controllers\Billing;

use App\Domain\Billing\SubscriptionBilling;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Receives Chapa webhooks. The body is persisted durably and the transaction is
 * re-verified server-side before any activation; forged/duplicate events are
 * handled safely (BIL-03/05, AT-06). Always acknowledges after safe persistence.
 */
class ChapaWebhookController
{
    public function __invoke(Request $request, SubscriptionBilling $billing): JsonResponse
    {
        $signature = $request->header('Chapa-Signature')
            ?? $request->header('x-chapa-signature');

        $event = $billing->ingestWebhook($request->getContent(), $signature);

        return response()->json([
            'received' => true,
            'signature_valid' => $event->signature_valid,
        ]);
    }
}
