<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Services;

use App\Domain\Restaurant\Models\KitchenTicket;
use App\Domain\Restaurant\Models\Order;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Routes newly-sent order lines to the kitchen as a single ticket, and drives
 * KDS status transitions New→Accepted→Preparing→Ready→Served (KDS-01/02).
 * Each send produces exactly one new ticket (POS-04).
 */
final class KitchenService
{
    public function __construct(private readonly OrderService $orders) {}

    public function sendToKitchen(Order $order, ?int $stationId = null): KitchenTicket
    {
        $draftLines = $order->lines()->where('status', 'draft')->get();

        if ($draftLines->isEmpty()) {
            throw new RuntimeException('No new lines to send to the kitchen.');
        }

        return DB::transaction(function () use ($order, $draftLines, $stationId) {
            $ticket = KitchenTicket::create([
                'order_id' => $order->id,
                'station_id' => $stationId,
                'status' => 'new',
                'routed_at' => now(),
            ]);

            foreach ($draftLines as $line) {
                $line->update(['status' => 'sent', 'sent_at' => now()]);
                $ticket->lines()->create(['order_line_id' => $line->id]);
            }

            if (in_array($order->status, ['open'], true)) {
                $order->update(['status' => 'sent']);
            }

            $this->orders->event($order, 'sent_to_kitchen', ['ticket_id' => $ticket->id, 'lines' => $draftLines->count()]);

            return $ticket;
        });
    }

    public function advance(KitchenTicket $ticket, string $to): KitchenTicket
    {
        $flow = KitchenTicket::FLOW;
        $currentIndex = array_search($ticket->status, $flow, true);
        $targetIndex = array_search($to, $flow, true);

        if ($targetIndex === false) {
            throw new RuntimeException("Unknown KDS status: {$to}");
        }

        // Forward-only transitions (recall/reroute are explicit, separate actions).
        if ($targetIndex <= $currentIndex) {
            throw new RuntimeException("Cannot move ticket from {$ticket->status} to {$to}.");
        }

        $ticket->status = $to;
        if ($to === 'ready') {
            $ticket->ready_at = now();
        }
        $ticket->save();

        return $ticket;
    }
}
