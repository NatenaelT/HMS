<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Access\Models\Role;
use App\Domain\Access\RoleProvisioner;
use App\Domain\Localization\Models\Locale;
use App\Domain\Registry\Models\Domain;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class PlatformSeeder extends Seeder
{
    public function run(): void
    {
        Locale::updateOrCreate(['code' => 'en'], ['name' => 'English', 'native_name' => 'English', 'is_active' => true]);
        Locale::updateOrCreate(['code' => 'am'], ['name' => 'Amharic', 'native_name' => 'አማርኛ', 'is_active' => true]);

        $provisioner = app(RoleProvisioner::class);
        $provisioner->syncPermissions();
        $provisioner->provisionPlatformRoles();

        // Platform super admin (fictional demo account; rotate for real use).
        $admin = User::updateOrCreate(
            ['email' => 'platform@betanor.test'],
            ['name' => 'Betanor Platform Admin', 'password' => Hash::make('password'), 'is_platform_staff' => true, 'mfa_enabled' => false],
        );
        $superRole = Role::whereNull('tenant_id')->where('key', 'platform_super_admin')->first();
        if ($superRole) {
            $admin->platformRoles()->syncWithoutDetaching([$superRole->id]);
        }

        // Central hosts in the registry (DOM-01). Tenant hosts are added per tenant.
        Domain::updateOrCreate(['host' => config('betanor.hosts.platform_admin')], ['tenant_id' => null, 'type' => 'platform_admin', 'status' => 'active']);
        Domain::updateOrCreate(['host' => config('betanor.hosts.billing')], ['tenant_id' => null, 'type' => 'billing', 'status' => 'active']);
    }
}
