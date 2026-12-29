<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Access\Models\Role;
use App\Domain\Access\RoleProvisioner;
use App\Domain\Tenancy\Models\Membership;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Creates one demo login for every system role so the owner can explore each
 * role's view. Platform roles get platform-staff users; tenant roles get a
 * membership in the real Betanor tenant with an unscoped role assignment
 * (grants the role's permissions tenant-wide for demo purposes).
 *
 * Passwords are strong and random; each is printed once to the command output
 * so they can be recorded. Nothing is written to any file or log. Re-running
 * rotates the passwords. These are demo accounts, not the real admin/owner.
 */
class DemoUsersSeeder extends Seeder
{
    /** @var array<int, array{email: string, name: string, password: string, role: string}> */
    private array $created = [];

    public function run(): void
    {
        $provisioner = app(RoleProvisioner::class);

        // Platform (central) demo roles -> platform-staff users.
        $platform = [
            'platform_super_admin' => ['demo.superadmin@betanor.et', 'Demo Super Admin'],
            'platform_billing_support' => ['demo.billing@betanor.et', 'Demo Billing / Support'],
        ];

        // Tenant demo roles -> membership in the real Betanor tenant.
        $tenantRoles = [
            'tenant_owner' => ['demo.owner@betanor.et', 'Demo Owner'],
            'manager' => ['demo.manager@betanor.et', 'Demo Manager'],
            'front_desk' => ['demo.frontdesk@betanor.et', 'Demo Front Desk'],
            'waiter' => ['demo.waiter@betanor.et', 'Demo Waiter'],
            'cashier' => ['demo.cashier@betanor.et', 'Demo Cashier'],
            'kitchen' => ['demo.kitchen@betanor.et', 'Demo Kitchen / Bar'],
            'housekeeping' => ['demo.housekeeping@betanor.et', 'Demo Housekeeping'],
            'storekeeper' => ['demo.storekeeper@betanor.et', 'Demo Storekeeper'],
            'purchasing' => ['demo.purchasing@betanor.et', 'Demo Purchasing'],
            'finance' => ['demo.finance@betanor.et', 'Demo Finance'],
            'hr' => ['demo.hr@betanor.et', 'Demo HR'],
            'auditor' => ['demo.auditor@betanor.et', 'Demo Auditor'],
        ];

        $provisioner->syncPermissions();
        $provisioner->provisionPlatformRoles();

        foreach ($platform as $key => [$email, $name]) {
            $role = Role::query()->whereNull('tenant_id')->where('key', $key)->first();
            if ($role === null) {
                continue;
            }
            $password = $this->strongPassword();
            $user = User::updateOrCreate(
                ['email' => $email],
                ['name' => $name, 'password' => Hash::make($password), 'is_platform_staff' => true, 'mfa_enabled' => false],
            );
            $user->platformRoles()->syncWithoutDetaching([$role->id]);
            $this->created[] = ['email' => $email, 'name' => $name, 'password' => $password, 'role' => $role->name];
        }

        $tenant = Tenant::query()->where('slug', 'hotel')->first();
        if ($tenant !== null) {
            $provisioner->provisionTenantRoles($tenant);

            foreach ($tenantRoles as $key => [$email, $name]) {
                $role = Role::query()->where('tenant_id', $tenant->id)->where('key', $key)->first();
                if ($role === null) {
                    continue;
                }
                $password = $this->strongPassword();
                $user = User::updateOrCreate(
                    ['email' => $email],
                    ['name' => $name, 'password' => Hash::make($password)],
                );
                $membership = Membership::updateOrCreate(
                    ['user_id' => $user->id, 'tenant_id' => $tenant->id],
                    ['status' => 'active'],
                );
                $membership->roleAssignments()->firstOrCreate(
                    ['role_id' => $role->id, 'scope_type' => null, 'scope_id' => null],
                );
                $this->created[] = ['email' => $email, 'name' => $name, 'password' => $password, 'role' => $role->name];
            }
        }

        $this->report();
    }

    private function strongPassword(): string
    {
        // 18 chars: upper + lower + digits + symbol, random per user.
        return 'D' . bin2hex(random_bytes(7)) . '#' . random_int(10, 99);
    }

    private function report(): void
    {
        $out = $this->command?->getOutput();
        if ($out === null) {
            return;
        }
        $out->writeln('');
        $out->writeln('===== DEMO CREDENTIALS (record now; not stored anywhere) =====');
        foreach ($this->created as $c) {
            $out->writeln(sprintf('CRED | %-20s | %-22s | %s', $c['role'], $c['email'], $c['password']));
        }
        $out->writeln(sprintf('===== %d demo accounts =====', count($this->created)));
    }
}
