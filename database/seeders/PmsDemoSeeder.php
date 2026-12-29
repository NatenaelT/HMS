<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Pms\Models\Room;
use App\Domain\Pms\Models\RoomType;
use App\Domain\Pms\Services\NightAuditService;
use App\Domain\Tenancy\Models\Property;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Sample rooms + rates for the hotel tenant (Addis Grand), so the PMS slice is
 * demonstrable. ETB minor units. Tenant-scoped.
 */
class PmsDemoSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::where('slug', 'addisgrand')->first();
        if ($tenant === null) {
            return;
        }

        app(TenantContext::class)->withTenant($tenant, function () use ($tenant) {
            $property = Property::where('name', 'Addis Grand Hotel')->first();
            if ($property === null) {
                return;
            }

            $types = [
                ['Standard', 'STD', 450000, 2, 2, ['101', '102', '103', '104', '105']],
                ['Deluxe', 'DLX', 750000, 2, 3, ['201', '202', '203']],
                ['Suite', 'STE', 1500000, 2, 4, ['301']],
            ];

            foreach ($types as [$name, $code, $rate, $occ, $max, $rooms]) {
                $type = RoomType::firstOrCreate(
                    ['tenant_id' => $tenant->id, 'property_id' => $property->id, 'name' => $name],
                    ['code' => $code, 'base_rate_minor' => $rate, 'default_occupancy' => $occ, 'max_occupancy' => $max],
                );

                $type->ratePlans()->firstOrCreate(
                    ['name' => 'Rack rate'],
                    ['rate_minor' => $rate, 'priority' => 0],
                );

                foreach ($rooms as $number) {
                    Room::firstOrCreate(
                        ['tenant_id' => $tenant->id, 'property_id' => $property->id, 'number' => $number],
                        ['room_type_id' => $type->id],
                    );
                }
            }

            // Initialise the property's business date (today).
            app(NightAuditService::class)->currentBusinessDate($property, Carbon::today());
        });
    }
}
