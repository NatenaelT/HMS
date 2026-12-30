<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Commercial\Models\Addon;
use Illuminate\Database\Seeder;

/**
 * Seeds a starter add-on catalogue (brief §10). Prices are SAMPLE values in
 * integer minor units (ETB) — owner-configurable, not committed pricing.
 */
class AddonSeeder extends Seeder
{
    public function run(): void
    {
        // [code, name, category, price_minor, billing_frequency, unit, feature_key, meter_key]
        $addons = [
            ['extra_employees', 'Additional employees (pack of 5)', 'staff', 50000, 'monthly', 'per 5 staff / month', null, 'active_staff'],
            ['extra_rooms', 'Additional rooms (pack of 10)', 'rooms', 80000, 'monthly', 'per 10 rooms / month', null, 'rooms'],
            ['extra_branch', 'Additional branch', 'branches', 150000, 'monthly', 'per branch / month', null, 'branches'],
            ['extra_pos', 'Additional POS terminal', 'pos', 30000, 'monthly', 'per terminal / month', null, 'pos_devices'],
            ['extra_storage', 'Additional storage (10 GB)', 'storage', 20000, 'monthly', 'per 10 GB / month', null, 'storage_mb'],
            ['analytics', 'Advanced analytics', 'analytics', 120000, 'monthly', null, null, null],
            ['local_server', 'Local server installation', 'local_server', 500000, 'one_time', null, 'lan_edge', null],
            ['printer_integration', 'Printer integration', 'printer', 45000, 'one_time', 'per setup', null, null],
            ['premium_support', 'Premium support', 'support', 200000, 'monthly', null, null, null],
            ['training', 'Training and implementation', 'training', 350000, 'one_time', 'per engagement', null, null],
        ];

        $order = 0;
        foreach ($addons as [$code, $name, $category, $price, $freq, $unit, $feature, $meter]) {
            $order++;
            Addon::updateOrCreate(['code' => $code], [
                'name' => $name,
                'category' => $category,
                'price_minor' => $price,
                'currency' => 'ETB',
                'unit' => $unit,
                'default_quantity' => 1,
                'billing_frequency' => $freq,
                'feature_key' => $feature,
                'capacity_meter_key' => $meter,
                'is_active' => true,
                'sort_order' => $order,
            ]);
        }
    }
}
