<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Events;

use App\Domain\Restaurant\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired once when an order's balance is first fully settled. Lets other modules
 * (e.g. inventory recipe depletion) react without the POS knowing about them.
 */
class OrderPaid
{
    use Dispatchable;

    public function __construct(public readonly Order $order) {}
}
