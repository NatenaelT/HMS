<?php

declare(strict_types=1);

namespace App\Domain\Crm\Services;

use App\Domain\Crm\Exceptions\CrmException;
use App\Domain\Crm\Models\Coupon;
use App\Domain\Crm\Models\Customer;
use App\Domain\Crm\Models\LoyaltyTransaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Loyalty points as a signed ledger (CRM-02). Balance is the sum of all
 * points rows; earning adds, redeeming subtracts after a sufficient-balance
 * check. Every write is idempotent on (tenant_id, source_key). Coupon
 * redemption enforces active window and max-redemption limits atomically.
 */
class LoyaltyService
{
    public function balance(Customer $customer): int
    {
        return (int) LoyaltyTransaction::query()
            ->where('customer_id', $customer->id)
            ->sum('points');
    }

    public function earn(Customer $customer, int $points, string $sourceKey, ?string $reference = null): LoyaltyTransaction
    {
        if ($points <= 0) {
            throw new CrmException('Earned points must be positive.');
        }

        return $this->post($customer, $points, 'earn', $sourceKey, $reference);
    }

    public function redeem(Customer $customer, int $points, string $sourceKey, ?string $reference = null): LoyaltyTransaction
    {
        if ($points <= 0) {
            throw new CrmException('Redeemed points must be positive.');
        }
        if ($this->balance($customer) < $points) {
            throw new CrmException('Insufficient loyalty balance.');
        }

        return $this->post($customer, -$points, 'redeem', $sourceKey, $reference);
    }

    /**
     * Redeem a coupon once, honouring active window and max-redemption limit.
     * Returns the discount in minor units for the given subtotal.
     */
    public function redeemCoupon(Coupon $coupon, int $subtotalMinor, ?Carbon $on = null): int
    {
        return DB::transaction(function () use ($coupon, $subtotalMinor, $on) {
            /** @var Coupon $locked */
            $locked = Coupon::query()->lockForUpdate()->findOrFail($coupon->id);

            if (! $locked->isRedeemable($on)) {
                throw new CrmException('Coupon is not redeemable (inactive, expired, or at its redemption limit).');
            }

            $discount = $locked->kind === 'percent'
                ? intdiv($subtotalMinor * $locked->value + 5000, 10000) // value is bps, half-up
                : min($locked->value, $subtotalMinor);                   // amount, never below zero

            $locked->increment('times_redeemed');

            return (int) $discount;
        });
    }

    private function post(Customer $customer, int $points, string $type, string $sourceKey, ?string $reference): LoyaltyTransaction
    {
        $existing = LoyaltyTransaction::query()
            ->where('source_key', $sourceKey)
            ->first();

        if ($existing !== null) {
            return $existing; // idempotent replay
        }

        return LoyaltyTransaction::create([
            'tenant_id' => $customer->tenant_id,
            'customer_id' => $customer->id,
            'points' => $points,
            'type' => $type,
            'reference' => $reference,
            'source_key' => $sourceKey,
            'occurred_at' => now(),
        ]);
    }
}
