<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Crm\Models\Coupon;
use App\Domain\Crm\Models\Customer;
use App\Domain\Crm\Models\Venue;
use App\Domain\Crm\Services\LoyaltyService;
use App\Domain\Messaging\Services\NotificationService;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample guests, a loyalty balance, a coupon and an event venue for the hotel
 * tenant (Addis Grand carries the 'events' entitlement). Editable later.
 */
class CrmDemoSeeder extends Seeder
{
    public function run(): void
    {
        $context = app(TenantContext::class);
        $tenant = Tenant::where('slug', 'addisgrand')->first();
        if ($tenant === null) {
            return;
        }

        $context->withTenant($tenant, function () use ($tenant) {
            $guest = Customer::firstOrCreate(
                ['tenant_id' => $tenant->id, 'email' => 'selam@example.com'],
                ['name' => 'Selam Tesfaye', 'phone' => '+251911000000', 'consent_marketing' => true],
            );

            app(LoyaltyService::class)->earn($guest, 500, 'seed:selam:welcome', 'Welcome bonus');

            Coupon::firstOrCreate(
                ['tenant_id' => $tenant->id, 'code' => 'WELCOME10'],
                ['kind' => 'percent', 'value' => 1000, 'max_redemptions' => 100, 'expires_on' => Carbon::now()->addMonths(3)],
            );

            Venue::firstOrCreate(
                ['tenant_id' => $tenant->id, 'name' => 'Grand Ballroom'],
                ['capacity' => 300],
            );

            // Sample consent-driven message (simulated transport — nothing real is sent).
            app(NotificationService::class)->queueForCustomer(
                $guest, 'service', 'email',
                'Thank you for staying with us — your loyalty balance is now 500 points.',
                'seed:selam:thanks', 'A note from '.$tenant->name,
            );
        });
    }
}
