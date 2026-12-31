<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Services;

use App\Domain\Restaurant\Models\KitchenTicket;
use App\Domain\Restaurant\Models\Order;
use App\Domain\Restaurant\Models\OrderLine;
use Illuminate\Support\Collection;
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

        return $this->routeLines($order, $draftLines, $stationId);
    }

    /**
     * Send only the draft lines of a given course (spec §12 course sequencing /
     * partial submission). Lets starters go to the kitchen before mains.
     */
    public function sendCourse(Order $order, int $course, ?int $stationId = null): KitchenTicket
    {
        $draftLines = $order->lines()->where('status', 'draft')->where('course', $course)->get();

        return $this->routeLines($order, $draftLines, $stationId, ['course' => $course]);
    }

    /**
     * Cancel an already-sent item as a recorded kitchen amendment (spec §12): the
     * line is voided and a separate amendment ticket is routed so the kitchen sees
     * the change instead of a silently rewritten instruction.
     */
    public function amendSentLine(Order $order, OrderLine $line, string $reason): KitchenTicket
    {
        if ($line->status !== 'sent') {
            throw new RuntimeException('Only an item already sent to the kitchen can be amended.');
        }
        if ($order->isPaid() || $order->status === 'void') {
            throw new RuntimeException('A settled or voided order cannot be amended.');
        }

        return DB::transaction(function () use ($order, $line, $reason) {
            $ticket = KitchenTicket::create([
                'order_id' => $order->id,
                'station_id' => null,
                'kind' => 'amendment',
                'note' => "CANCEL: {$line->name} — {$reason}",
                'status' => 'new',
                'routed_at' => now(),
            ]);
            $ticket->lines()->create(['order_line_id' => $line->id]);

            $line->update(['status' => 'void']);
            $this->orders->recalculate($order);
            $this->orders->event($order, 'line_amended', [
                'line_id' => $line->id, 'ticket_id' => $ticket->id, 'reason' => $reason,
            ]);

            return $ticket;
        });
    }

    /** @param Collection<int,OrderLine> $draftLines */
    private function routeLines(Order $order, Collection $draftLines, ?int $stationId, array $eventExtra = []): KitchenTicket
    {
        if ($order->isHeld()) {
            throw new RuntimeException('Resume the order before sending it to the kitchen.');
        }

        if ($order->requires_approval) {
            throw new RuntimeException('This guest order is awaiting waiter approval before it can be prepared.');
        }

        if ($draftLines->isEmpty()) {
            throw new RuntimeException('No new lines to send to the kitchen.');
        }

        return DB::transaction(function () use ($order, $draftLines, $stationId, $eventExtra) {
            $ticket = KitchenTicket::create([
                'order_id' => $order->id,
                'station_id' => $stationId,
                'kind' => 'order',
                'status' => 'new',
                'routed_at' => now(),
            ]);

            foreach ($draftLines as $line) {
                $line->update(['status' => 'sent', 'sent_at' => now()]);
                $ticket->lines()->create(['order_line_id' => $line->id]);
            }

            if ($order->status === 'open') {
                $order->update(['status' => 'sent']);
            }

            $this->orders->event($order, 'sent_to_kitchen', array_merge(
                ['ticket_id' => $ticket->id, 'lines' => $draftLines->count()], $eventExtra,
            ));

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
