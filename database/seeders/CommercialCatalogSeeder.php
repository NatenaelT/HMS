<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Commercial\Models\CapacityMeter;
use App\Domain\Commercial\Models\Feature;
use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\PlanVersion;
use Illuminate\Database\Seeder;

/**
 * Seeds the feature catalogue, capacity meters and the default editable plans.
 * Prices/limits are SAMPLE values — all owner-configurable, never hard-coded
 * business rules (SRS §2, PLT-02/08). ETB prices are in integer minor units.
 */
class CommercialCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $features = [
            'pos' => 'Restaurant POS', 'kds' => 'Kitchen Display', 'pms' => 'Hotel PMS',
            'inventory' => 'Inventory & Stores', 'procurement' => 'Procurement',
            'finance' => 'Finance & Control', 'events' => 'Events & Catering',
            'loyalty' => 'CRM & Loyalty', 'multi_property' => 'Multi-property', 'lan_edge' => 'Managed LAN edge',
            'hr' => 'HR & Payroll', 'maintenance' => 'Engineering & Maintenance',
            'laundry' => 'Laundry & Valet', 'minibar' => 'Minibar', 'concierge' => 'Concierge & Guest Requests',
            'security_incident' => 'Security & Incident', 'food_safety' => 'Food Safety (HACCP)',
            'quality_compliance' => 'Quality & Compliance', 'sustainability' => 'Sustainability',
            'accounts_receivable' => 'Accounts Receivable', 'cash_treasury' => 'Cash & Treasury',
            'budget_cost_control' => 'Budget & Cost Control', 'fixed_assets' => 'Fixed Asset Management',
            'tax_fiscal' => 'Tax & Fiscal Management', 'table_reservation' => 'Table Reservation',
            'room_service' => 'Room Service', 'bar_management' => 'Bar Management',
            'spa_wellness' => 'Spa & Wellness', 'gym_recreation' => 'Gym & Recreation',
            'vip_guest' => 'VIP Guest Management', 'transportation_fleet' => 'Transportation & Fleet',
            'workforce_management' => 'Workforce Management', 'food_delivery' => 'Food Delivery & Tracking', 'bi_analytics' => 'BI & Analytics',
        ];
        foreach ($features as $key => $name) {
            Feature::updateOrCreate(['key' => $key], ['name' => $name]);
        }

        $meters = [
            'properties' => 'Properties', 'branches' => 'Branches', 'outlets' => 'Outlets',
            'restaurants' => 'Restaurants', 'rooms' => 'Rooms',
            'pos_devices' => 'POS devices', 'waiter_devices' => 'Waiter devices',
            'kds_devices' => 'KDS devices', 'delivery_personnel' => 'Delivery personnel',
            'active_staff' => 'Active staff', 'edge_sites' => 'Edge sites',
            'storage_mb' => 'Storage (MB)', 'transactions' => 'Transactions / period',
        ];
        foreach ($meters as $key => $name) {
            CapacityMeter::updateOrCreate(['key' => $key], ['name' => $name, 'unit' => 'count']);
        }

        // plan key => [name, price_minor, trial_days, features[], limits{meter=>[soft,hard]}]
        $plans = [
            'restaurant_lite' => [
                'Restaurant Lite', 150000, 14, ['pos'],
                ['outlets' => [null, 1], 'pos_devices' => [null, 2], 'active_staff' => [8, 10]],
            ],
            'restaurant_pro' => [
                'Restaurant Pro', 350000, 14, ['pos', 'kds', 'inventory', 'procurement', 'loyalty', 'food_safety', 'table_reservation', 'bar_management', 'food_delivery'],
                ['outlets' => [null, 1], 'pos_devices' => [4, 5], 'kds_devices' => [null, 2], 'active_staff' => [20, 25]],
            ],
            'hotel_essential' => [
                'Hotel Essential', 400000, 14, ['pms', 'laundry'],
                ['properties' => [null, 1], 'rooms' => [25, 30], 'pos_devices' => [null, 1]],
            ],
            'hotel_pro' => [
                'Hotel Pro', 900000, 14, ['pms', 'pos', 'kds', 'inventory', 'procurement', 'finance', 'events', 'lan_edge', 'hr', 'maintenance', 'laundry', 'minibar', 'concierge', 'security_incident', 'food_safety', 'quality_compliance', 'sustainability', 'accounts_receivable', 'cash_treasury', 'budget_cost_control', 'fixed_assets', 'tax_fiscal', 'table_reservation', 'room_service', 'bar_management', 'spa_wellness', 'gym_recreation', 'vip_guest', 'transportation_fleet', 'workforce_management', 'food_delivery', 'bi_analytics'],
                ['properties' => [null, 1], 'rooms' => [90, 100], 'pos_devices' => [null, 8], 'kds_devices' => [null, 3], 'edge_sites' => [null, 1]],
            ],
            'enterprise' => [
                'Enterprise', 2500000, 30,
                array_keys($features),
                ['properties' => [null, null], 'rooms' => [null, null], 'pos_devices' => [null, null]],
            ],
        ];

        foreach ($plans as $key => [$name, $price, $trial, $featureKeys, $limits]) {
            $plan = Plan::updateOrCreate(['key' => $key], ['name' => $name, 'is_active' => true]);

            $version = PlanVersion::updateOrCreate(
                ['plan_id' => $plan->id, 'version' => 1],
                [
                    'currency' => 'ETB',
                    'price_minor' => $price,
                    'billing_period' => 'monthly',
                    'trial_days' => $trial,
                    'state' => 'published',
                    'effective_at' => now(),
                ],
            );

            $version->features()->sync(Feature::whereIn('key', $featureKeys)->pluck('id'));

            foreach ($limits as $meterKey => [$soft, $hard]) {
                $meter = CapacityMeter::where('key', $meterKey)->first();
                if ($meter === null) {
                    continue;
                }
                $version->limits()->updateOrCreate(
                    ['capacity_meter_id' => $meter->id],
                    ['soft_limit' => $soft, 'hard_limit' => $hard],
                );
            }
        }
    }
}
