<?php

declare(strict_types=1);

namespace App\Domain\Access;

/**
 * The authoritative, code-defined catalogue of atomic permissions and the
 * default system-role -> permission mapping. Seeded into the DB. Tenants build
 * custom roles only from permissions they are granted (SRS §3, ADM-02).
 *
 * Phase 1 wires the permissions needed now (platform, roles, config,
 * localisation, billing). Operational module permissions (POS, PMS, …) are
 * added with their modules in later phases.
 */
final class PermissionRegistry
{
    /** @return array<string, array{module: string, description: string}> */
    public static function permissions(): array
    {
        return [
            // Platform / control plane
            'platform.tenants.view' => ['module' => 'SaaS', 'description' => 'View tenants in the platform console'],
            'platform.tenants.manage' => ['module' => 'SaaS', 'description' => 'Create and manage tenants'],
            'platform.plans.manage' => ['module' => 'SaaS', 'description' => 'Create/version plans and capacity'],
            'platform.domains.manage' => ['module' => 'SaaS', 'description' => 'Manage the hostname registry'],
            'platform.health.view' => ['module' => 'SaaS', 'description' => 'View platform health and metrics'],

            // Billing
            'billing.view' => ['module' => 'Billing', 'description' => 'View invoices and payment attempts'],
            'billing.manage' => ['module' => 'Billing', 'description' => 'Manage billing, refunds and reconciliation'],

            // Tenant administration
            'tenant.settings.manage' => ['module' => 'Admin', 'description' => 'Manage tenant profile and settings'],
            'tenant.roles.manage' => ['module' => 'Admin', 'description' => 'Manage tenant roles and assignments'],
            'config.view' => ['module' => 'Admin', 'description' => 'View configuration versions'],
            'config.publish' => ['module' => 'Admin', 'description' => 'Publish and roll back configuration'],

            // Localisation (LOC-03/04)
            'translations.view' => ['module' => 'Localization', 'description' => 'View the translation editor'],
            'translations.edit' => ['module' => 'Localization', 'description' => 'Edit tenant translation drafts'],
            'translations.publish' => ['module' => 'Localization', 'description' => 'Publish a translation version'],
            'translations.rollback' => ['module' => 'Localization', 'description' => 'Roll back to an earlier version'],
        ];
    }

    /**
     * Default permissions per system role.
     *
     * @return array<string, array{name: string, scope_level: string, platform?: bool, permissions: array<int, string>|string}>
     */
    public static function systemRoles(): array
    {
        return [
            'platform_super_admin' => [
                'name' => 'Platform Super Admin',
                'scope_level' => 'platform',
                'platform' => true,
                'permissions' => '*', // every permission
            ],
            'platform_billing_support' => [
                'name' => 'Platform Billing / Support',
                'scope_level' => 'platform',
                'platform' => true,
                'permissions' => ['platform.tenants.view', 'billing.view', 'billing.manage', 'platform.health.view'],
            ],
            'tenant_owner' => [
                'name' => 'Tenant Owner',
                'scope_level' => 'tenant',
                'permissions' => [
                    'tenant.settings.manage', 'tenant.roles.manage',
                    'config.view', 'config.publish',
                    'translations.view', 'translations.edit', 'translations.publish', 'translations.rollback',
                    'billing.view',
                ],
            ],
            'manager' => [
                'name' => 'Manager',
                'scope_level' => 'property',
                'permissions' => ['config.view', 'translations.view'],
            ],
            'front_desk' => ['name' => 'Front Desk / Reservations', 'scope_level' => 'property', 'permissions' => []],
            'waiter' => ['name' => 'Waiter', 'scope_level' => 'outlet', 'permissions' => []],
            'cashier' => ['name' => 'Cashier', 'scope_level' => 'outlet', 'permissions' => []],
            'kitchen' => ['name' => 'Kitchen / Bar', 'scope_level' => 'outlet', 'permissions' => []],
            'housekeeping' => ['name' => 'Housekeeping / Maintenance', 'scope_level' => 'property', 'permissions' => []],
            'storekeeper' => ['name' => 'Storekeeper', 'scope_level' => 'tenant', 'permissions' => []],
            'purchasing' => ['name' => 'Purchasing', 'scope_level' => 'tenant', 'permissions' => []],
            'finance' => ['name' => 'Finance / Accountant', 'scope_level' => 'tenant', 'permissions' => []],
            'hr' => ['name' => 'HR', 'scope_level' => 'tenant', 'permissions' => []],
            'auditor' => ['name' => 'Auditor', 'scope_level' => 'tenant', 'permissions' => ['config.view', 'translations.view']],
        ];
    }
}
