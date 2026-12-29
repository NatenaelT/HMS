<?php

declare(strict_types=1);

use App\Http\Controllers\Billing\ChapaWebhookController;
use Illuminate\Support\Facades\Route;

/*
 * Chapa subscription webhook (BIL-03). Arrives on the billing host; signature is
 * verified server-side and the transaction is re-verified directly with the
 * provider before any activation. No tenant membership applies here.
 */
Route::post('/billing/chapa/webhook', ChapaWebhookController::class)->name('billing.chapa.webhook');
