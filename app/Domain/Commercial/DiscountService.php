<?php

declare(strict_types=1);

namespace App\Domain\Commercial;

use App\Domain\Commercial\Exceptions\CheckoutException;
use App\Domain\Commercial\Models\Discount;
use App\Domain\Commercial\Models\PlanVersion;

/**
 * Server-side promotional code validation & calculation (spec §24, §35).
 *
 * The browser only submits a code. Eligibility (window, usage cap, minimum
 * purchase, package restriction) and the discount amount are resolved here from
 * the stored discount record — never trusted from the request.
 */
final class DiscountService
{
    /**
     * Resolve a code against a subtotal (package + add-ons, in minor units).
     *
     * @return array{discount: Discount, discount_minor: int, requires_approval: bool}
     *
     * @throws CheckoutException when the code is invalid or ineligible
     */
    public function apply(string $code, PlanVersion $version, int $subtotalMinor): array
    {
        $discount = Discount::where('code', $code)->where('is_active', true)->first();

        if ($discount === null) {
            throw new CheckoutException('Invalid or inactive promotional code.');
        }

        $now = now();

        if ($discount->starts_at !== null && $now->lt($discount->starts_at)) {
            throw new CheckoutException('This promotional code is not yet active.');
        }

        if ($discount->expires_at !== null && $now->gt($discount->expires_at)) {
            throw new CheckoutException('This promotional code has expired.');
        }

        if ($discount->max_uses !== null && $discount->used_count >= $discount->max_uses) {
            throw new CheckoutException('This promotional code has reached its usage limit.');
        }

        if ($subtotalMinor < (int) $discount->min_purchase_minor) {
            throw new CheckoutException('This promotional code requires a higher order total.');
        }

        $eligible = $discount->plan_ids;
        if (is_array($eligible) && $eligible !== [] && ! in_array($version->plan_id, $eligible, true)) {
            throw new CheckoutException('This promotional code does not apply to the selected package.');
        }

        return [
            'discount' => $discount,
            'discount_minor' => $this->amount($discount, $subtotalMinor),
            'requires_approval' => (bool) $discount->requires_approval,
        ];
    }

    /** Compute the capped discount amount in minor units (never exceeds the subtotal). */
    public function amount(Discount $discount, int $subtotalMinor): int
    {
        $raw = $discount->type === Discount::TYPE_FIXED
            ? (int) $discount->value
            : intdiv($subtotalMinor * (int) $discount->value, 100);

        if ($discount->max_discount_minor !== null) {
            $raw = min($raw, (int) $discount->max_discount_minor);
        }

        return max(0, min($raw, $subtotalMinor));
    }

    /** Record one use of a code (called when a quotation converts to an invoice). */
    public function recordUse(Discount $discount): void
    {
        $discount->increment('used_count');
    }
}
