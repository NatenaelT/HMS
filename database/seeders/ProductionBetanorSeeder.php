<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Access\Models\Role;
use App\Domain\Access\RoleProvisioner;
use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Registry\Models\Domain;
use App\Domain\Tenancy\Models\Membership;
use App\Domain\Tenancy\Models\Outlet;
use App\Domain\Tenancy\Models\Property;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Production bootstrap: one real platform admin + the real Betanor tenant
 * (slug "hotel" -> hotel.betanor.et). Loads NO fictional demo tenants.
 * Passwords/emails come from SEED_* env vars so no secret is hardcoded.
 */
class ProductionBetanorSeeder extends Seeder
{
    public function run(): void
    {
        $provisioner = app(RoleProvisioner::class);
        $context = app(TenantContext::class);

        $adminEmail = getenv('SEED_ADMIN_EMAIL') ?: 'admin@betanor.et';
        $ownerEmail = getenv('SEED_OWNER_EMAIL') ?: 'manager@betanor.et';
        $adminPw = getenv('SEED_ADMIN_PW') ?: ('Chg!' . bin2hex(random_bytes(6)));
        $ownerPw = getenv('SEED_OWNER_PW') ?: ('Chg!' . bin2hex(random_bytes(6)));

        // Remove the fictional demo platform admin if the PlatformSeeder created it.
        User::where('email', 'platform@betanor.test')->delete();

        // Real platform super admin.
        $admin = User::updateOrCreate(
            ['email' => $adminEmail],
            ['name' => 'Betanor Platform Admin', 'password' => Hash::make($adminPw), 'is_platform_staff' => true, 'mfa_enabled' => false],
        );
        $superRole = Role::whereNull('tenant_id')->where('key', 'platform_super_admin')->first();
        if ($superRole) {
            $admin->platformRoles()->syncWithoutDetaching([$superRole->id]);
        }

        // Real tenant: slug "hotel" resolves from hotel.betanor.et.
        $t = Tenant::updateOrCreate(['slug' => 'hotel'], [
            'name' => 'Betanor Hotel',
            'legal_name' => 'Betanor Hospitality',
            'timezone' => 'Africa/Addis_Ababa',
            'currency' => 'ETB',
            'default_locale' => 'en',
            'enabled_locales' => ['en', 'am'],
            'brand' => ['primary' => '#0f1f3d'],
            'status' => 'active',
        ]);
        $provisioner->provisionTenantRoles($t);

        $owner = User::updateOrCreate(
            ['email' => $ownerEmail],
            ['name' => 'Betanor Manager', 'password' => Hash::make($ownerPw)],
        );
        $membership = Membership::updateOrCreate(
            ['user_id' => $owner->id, 'tenant_id' => $t->id],
            ['status' => 'active'],
        );
        $ownerRole = Role::where('tenant_id', $t->id)->where('key', 'tenant_owner')->first();
        if ($ownerRole) {
            $membership->roleAssignments()->firstOrCreate(['role_id' => $ownerRole->id, 'scope_type' => null, 'scope_id' => null]);
        }

        $context->withTenant($t, function () use ($t) {
            $property = Property::firstOrCreate(['tenant_id' => $t->id, 'name' => 'Betanor Hotel'], ['status' => 'active']);
            Outlet::firstOrCreate(['tenant_id' => $t->id, 'name' => 'Main Restaurant'], ['property_id' => $property->id, 'type' => 'restaurant']);
        });

        $plan = Plan::where('key', 'hotel_pro')->with('versions')->first();
        $version = $plan?->versions->firstWhere('version', 1);
        if ($version !== null) {
            $context->withTenant($t, function () use ($t, $version) {
                Subscription::updateOrCreate(
                    ['tenant_id' => $t->id],
                    ['plan_version_id' => $version->id, 'state' => 'active', 'current_period_end' => now()->addMonth()],
                );
            });
        }

        Domain::updateOrCreate(['host' => 'hotel.betanor.et'], ['tenant_id' => $t->id, 'type' => 'tenant', 'status' => 'active']);
    }
}
