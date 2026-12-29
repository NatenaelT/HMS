<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Crm\Exceptions\CrmException;
use App\Domain\Crm\Models\Coupon;
use App\Domain\Crm\Models\Customer;
use App\Domain\Crm\Services\LoyaltyService;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * CRM-02 — loyalty earn/redeem is a signed, idempotent ledger; redemption can't
 * overdraw; coupons honour expiry and redemption limits.
 */
class CrmLoyaltyTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private function customer(Tenant $tenant): Customer
    {
        return Customer::create(['tenant_id' => $tenant->id, 'name' => 'Guest']);
    }

    public function test_earn_and_redeem_track_balance_and_are_idempotent(): void
    {
        $tenant = $this->makeTenant('loy_a');

        $this->withinTenant($tenant, function () use ($tenant) {
            $loyalty = app(LoyaltyService::class);
            $c = $this->customer($tenant);

            $loyalty->earn($c, 200, 'order:1');
            $loyalty->earn($c, 200, 'order:1'); // replay, no double credit
            $loyalty->redeem($c, 50, 'redeem:1');

            $this->assertSame(150, $loyalty->balance($c));
        });
    }

    public function test_cannot_redeem_more_than_balance(): void
    {
        $tenant = $this->makeTenant('loy_b');

        $this->withinTenant($tenant, function () use ($tenant) {
            $loyalty = app(LoyaltyService::class);
            $c = $this->customer($tenant);
            $loyalty->earn($c, 30, 'order:1');

            $this->expectException(CrmException::class);
            $loyalty->redeem($c, 100, 'redeem:over');
        });
    }

    public function test_expired_or_exhausted_coupon_is_rejected(): void
    {
        $tenant = $this->makeTenant('loy_c');

        $this->withinTenant($tenant, function () use ($tenant) {
            $loyalty = app(LoyaltyService::class);

            $expired = Coupon::create([
                'tenant_id' => $tenant->id, 'code' => 'OLD10', 'kind' => 'percent',
                'value' => 1000, 'expires_on' => Carbon::yesterday(),
            ]);
            try {
                $loyalty->redeemCoupon($expired, 10000);
                $this->fail('Expired coupon should be rejected.');
            } catch (CrmException) {
                $this->assertTrue(true);
            }

            $limited = Coupon::create([
                'tenant_id' => $tenant->id, 'code' => 'ONCE', 'kind' => 'amount',
                'value' => 5000, 'max_redemptions' => 1,
            ]);
            $discount = $loyalty->redeemCoupon($limited, 10000);
            $this->assertSame(5000, $discount);
            $this->assertSame(1, $limited->fresh()->times_redeemed);

            $this->expectException(CrmException::class);
            $loyalty->redeemCoupon($limited->fresh(), 10000); // over the limit
        });
    }

    public function test_percent_coupon_discount_is_half_up(): void
    {
        $tenant = $this->makeTenant('loy_d');

        $this->withinTenant($tenant, function () use ($tenant) {
            $coupon = Coupon::create([
                'tenant_id' => $tenant->id, 'code' => 'P15', 'kind' => 'percent', 'value' => 1500,
            ]);
            // 15% of 333 minor = 49.95 -> 50 half-up
            $this->assertSame(50, app(LoyaltyService::class)->redeemCoupon($coupon, 333));
        });
    }
}
