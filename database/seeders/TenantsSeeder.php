<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Access\Models\Role;
use App\Domain\Access\RoleProvisioner;
use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Localization\TranslationEditor;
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
 * Two independent, fully fictional tenants with isolated data, brands, admins,
 * plans and locales (PLT-01, AT-01 baseline). Demo passwords are placeholders —
 * rotate before any real use.
 */
class TenantsSeeder extends Seeder
{
    public function run(): void
    {
        $provisioner = app(RoleProvisioner::class);
        $context = app(TenantContext::class);

        // --- Tenant A: a hotel, English default, Hotel Pro -------------------
        $a = Tenant::updateOrCreate(['slug' => 'addisgrand'], [
            'name' => 'Addis Grand Hotel',
            'legal_name' => 'Addis Grand Hospitality PLC (fictional)',
            'timezone' => 'Africa/Addis_Ababa',
            'currency' => 'ETB',
            'default_locale' => 'en',
            'enabled_locales' => ['en', 'am'],
            'brand' => ['primary' => '#0f1f3d'],
            'status' => 'active',
        ]);
        $provisioner->provisionTenantRoles($a);
        $this->owner($a, 'owner@addisgrand.test', 'Hanna Bekele');
        $context->withTenant($a, function () use ($a) {
            $property = Property::firstOrCreate(['tenant_id' => $a->id, 'name' => 'Addis Grand Hotel'], ['status' => 'active']);
            Outlet::firstOrCreate(['tenant_id' => $a->id, 'name' => 'Terrace Restaurant'], ['property_id' => $property->id, 'type' => 'restaurant']);
        });
        $this->subscribe($a, 'hotel_pro');
        Domain::updateOrCreate(['host' => 'addisgrand.betanor.et'], ['tenant_id' => $a->id, 'type' => 'tenant', 'status' => 'active']);
        // The configuration host the user asked us to use maps to this tenant locally.
        Domain::updateOrCreate(['host' => 'hotel.betanor.et'], ['tenant_id' => $a->id, 'type' => 'tenant', 'status' => 'active']);

        // Demonstrate a published Amharic override isolated to tenant A (AT-23).
        $editor = app(TranslationEditor::class);
        $draft = $editor->createDraft($a, 'am');
        $editor->putEntry($draft, 'home.welcome', 'እንኳን ወደ አዲስ ግራንድ ሆቴል በደህና መጡ');
        $editor->publish($draft);

        // --- Tenant B: a café, Amharic default, Restaurant Lite --------------
        $b = Tenant::updateOrCreate(['slug' => 'lalibelacafe'], [
            'name' => 'Lalibela Café',
            'legal_name' => 'Lalibela Café (fictional)',
            'timezone' => 'Africa/Addis_Ababa',
            'currency' => 'ETB',
            'default_locale' => 'am',
            'enabled_locales' => ['en', 'am'],
            'brand' => ['primary' => '#3d2b0f'],
            'status' => 'active',
        ]);
        $provisioner->provisionTenantRoles($b);
        $this->owner($b, 'owner@lalibelacafe.test', 'Samuel Tesfaye');
        $context->withTenant($b, function () use ($b) {
            Outlet::firstOrCreate(['tenant_id' => $b->id, 'name' => 'Lalibela Café'], ['property_id' => null, 'type' => 'cafe']);
        });
        $this->subscribe($b, 'restaurant_lite');
        Domain::updateOrCreate(['host' => 'lalibelacafe.betanor.et'], ['tenant_id' => $b->id, 'type' => 'tenant', 'status' => 'active']);
    }

    private function owner(Tenant $tenant, string $email, string $name): void
    {
        $user = User::updateOrCreate(['email' => $email], [
            'name' => $name,
            'password' => Hash::make('password'),
        ]);

        $membership = Membership::updateOrCreate(
            ['user_id' => $user->id, 'tenant_id' => $tenant->id],
            ['status' => 'active'],
        );

        $ownerRole = Role::where('tenant_id', $tenant->id)->where('key', 'tenant_owner')->first();
        if ($ownerRole) {
            $membership->roleAssignments()->firstOrCreate(['role_id' => $ownerRole->id, 'scope_type' => null, 'scope_id' => null]);
        }
    }

    private function subscribe(Tenant $tenant, string $planKey): void
    {
        $plan = Plan::where('key', $planKey)->with('versions')->first();
        $version = $plan?->versions->firstWhere('version', 1);

        if ($version === null) {
            return;
        }

        app(TenantContext::class)->withTenant($tenant, function () use ($tenant, $version) {
            Subscription::updateOrCreate(
                ['tenant_id' => $tenant->id],
                ['plan_version_id' => $version->id, 'state' => 'active', 'current_period_end' => now()->addMonth()],
            );
        });
    }
}
