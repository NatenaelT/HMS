<?php

declare(strict_types=1);

namespace App\Domain\Pms\Services;

use App\Domain\Pms\Models\Folio;
use App\Domain\Pms\Models\FolioPosting;
use App\Domain\Pms\Models\Reservation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Guest folio postings (PMS-08). Every posting is idempotent on source_key, so a
 * replayed nightly charge, POS room transfer or payment callback posts exactly
 * once (AT-04). Balance is always recomputed from the posting ledger (charges
 * positive, payments/credits negative) — it reconciles by construction.
 */
class FolioService
{
    public function openFor(Reservation $reservation): Folio
    {
        return Folio::firstOrCreate(
            ['reservation_id' => $reservation->id],
            ['status' => 'open', 'balance_minor' => 0],
        );
    }

    /**
     * Idempotent posting. Returns the posting (existing one on replay). A repeat
     * of source_key never changes the balance.
     */
    public function post(Folio $folio, string $type, string $description, int $amountMinor, Carbon $businessDate, string $sourceKey): FolioPosting
    {
        return DB::transaction(function () use ($folio, $type, $description, $amountMinor, $businessDate, $sourceKey) {
            $existing = FolioPosting::query()->where('source_key', $sourceKey)->first();
            if ($existing) {
                return $existing;
            }

            $posting = FolioPosting::create([
                'folio_id' => $folio->id,
                'type' => $type,
                'description' => $description,
                'amount_minor' => $amountMinor,
                'business_date' => $businessDate->toDateString(),
                'source_key' => $sourceKey,
                'posted_at' => now(),
            ]);

            $this->recalculate($folio);

            return $posting;
        });
    }

    /** Post a POS order charged to the room — once per order (PMS-08). */
    public function postPosCharge(Folio $folio, int $orderId, int $amountMinor, Carbon $businessDate, string $orderNumber): FolioPosting
    {
        return $this->post($folio, 'pos_charge', "POS order {$orderNumber}", $amountMinor, $businessDate, "pos:{$folio->tenant_id}:{$orderId}");
    }

    public function payment(Folio $folio, string $method, int $amountMinor, Carbon $businessDate, string $sourceKey): FolioPosting
    {
        return $this->post($folio, 'payment', "Payment ({$method})", -abs($amountMinor), $businessDate, $sourceKey);
    }

    public function recalculate(Folio $folio): Folio
    {
        $balance = (int) FolioPosting::query()->where('folio_id', $folio->id)->sum('amount_minor');
        $folio->forceFill(['balance_minor' => $balance])->save();

        return $folio->refresh();
    }
}
