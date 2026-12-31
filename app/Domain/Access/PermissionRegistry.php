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
            'platform.modules.view' => ['module' => 'SaaS', 'description' => 'View the central ERP module registry'],
            'platform.modules.manage' => ['module' => 'SaaS', 'description' => 'Register and configure ERP modules'],
            'platform.domains.manage' => ['module' => 'SaaS', 'description' => 'Manage the hostname registry'],
            'platform.health.view' => ['module' => 'SaaS', 'description' => 'View platform health and metrics'],
            'platform.audit.view' => ['module' => 'SaaS', 'description' => 'View the platform audit log'],
            'platform.users.manage' => ['module' => 'SaaS', 'description' => 'Manage platform staff accounts and roles'],
            'platform.masterdata.manage' => ['module' => 'SaaS', 'description' => 'Manage platform reference catalogues (master data)'],
            'platform.cms.manage' => ['module' => 'SaaS', 'description' => 'Manage the commercial website content (platform CMS)'],
            'platform.sales.view' => ['module' => 'Sales', 'description' => 'View the Betanor sales CRM (leads, opportunities, quotations, contracts)'],
            'platform.sales.manage' => ['module' => 'Sales', 'description' => 'Manage the sales pipeline and convert won deals to tenants'],
            'platform.support.view' => ['module' => 'Support', 'description' => 'View customer support tickets across tenants'],
            'platform.support.manage' => ['module' => 'Support', 'description' => 'Respond to, assign and resolve customer support tickets'],

            // Billing
            'billing.view' => ['module' => 'Billing', 'description' => 'View invoices and payment attempts'],
            'billing.manage' => ['module' => 'Billing', 'description' => 'Manage billing, refunds and reconciliation'],

            // Tenant administration
            'support.view' => ['module' => 'Admin', 'description' => 'View the tenant\'s support tickets'],
            'support.manage' => ['module' => 'Admin', 'description' => 'Open support tickets, reply and rate resolutions'],
            'tenant.settings.manage' => ['module' => 'Admin', 'description' => 'Manage tenant profile and settings'],
            'modules.view' => ['module' => 'Admin', 'description' => 'View the tenant module control center'],
            'tenant.roles.manage' => ['module' => 'Admin', 'description' => 'Manage tenant roles and assignments'],
            'tenant.users.manage' => ['module' => 'Admin', 'description' => 'Invite staff, assign roles and manage memberships'],
            'config.view' => ['module' => 'Admin', 'description' => 'View configuration versions'],
            'config.publish' => ['module' => 'Admin', 'description' => 'Publish and roll back configuration'],
            'structure.view' => ['module' => 'Admin', 'description' => 'View the business configuration structure'],
            'structure.manage' => ['module' => 'Admin', 'description' => 'Manage properties, buildings, floors, outlets, stations and departments'],
            'branding.manage' => ['module' => 'Admin', 'description' => 'Configure the tenant theme, branding and logo'],
            'domains.manage' => ['module' => 'Admin', 'description' => 'Request and manage the tenant custom domains'],

            // Localisation (LOC-03/04)
            'translations.view' => ['module' => 'Localization', 'description' => 'View the translation editor'],
            'translations.edit' => ['module' => 'Localization', 'description' => 'Edit tenant translation drafts'],
            'translations.publish' => ['module' => 'Localization', 'description' => 'Publish a translation version'],
            'translations.rollback' => ['module' => 'Localization', 'description' => 'Roll back to an earlier version'],

            // Restaurant POS / KDS (Phase 2 — POS, KDS)
            'pos.operate' => ['module' => 'POS', 'description' => 'Open orders, add items and send to kitchen'],
            'pos.discount' => ['module' => 'POS', 'description' => 'Apply discounts to an order'],
            'pos.void' => ['module' => 'POS', 'description' => 'Void order lines'],
            'pos.payment' => ['module' => 'POS', 'description' => 'Capture tenders and settle bills'],
            'pos.refund' => ['module' => 'POS', 'description' => 'Approve refunds against paid orders'],
            'pos.shift.manage' => ['module' => 'POS', 'description' => 'Open, reconcile and close cashier shifts'],
            'restaurant.floor.manage' => ['module' => 'POS', 'description' => 'Configure floors, seating areas and tables'],
            'restaurant.tables.operate' => ['module' => 'POS', 'description' => 'Seat, transfer and combine tables during service'],
            'restaurant.devices.manage' => ['module' => 'POS', 'description' => 'Enroll, revoke and lease POS / edge devices'],
            'kds.operate' => ['module' => 'KDS', 'description' => 'Advance kitchen tickets on the display'],
            'reservations.view' => ['module' => 'POS', 'description' => 'View the table reservation book'],
            'reservations.manage' => ['module' => 'POS', 'description' => 'Book and manage table reservations'],
            'room_service.view' => ['module' => 'POS', 'description' => 'View in-room dining orders'],
            'room_service.manage' => ['module' => 'POS', 'description' => 'Place and manage in-room dining orders'],
            'bar.view' => ['module' => 'POS', 'description' => 'View bar tabs'],
            'bar.manage' => ['module' => 'POS', 'description' => 'Open, add to, settle and void bar tabs'],
            'delivery.view' => ['module' => 'POS', 'description' => 'View delivery orders and tracking'],
            'delivery.manage' => ['module' => 'POS', 'description' => 'Place, dispatch and track delivery orders'],
            'spa.view' => ['module' => 'Guest', 'description' => 'View spa treatments and appointments'],
            'spa.manage' => ['module' => 'Guest', 'description' => 'Manage spa treatments and book appointments'],
            'recreation.view' => ['module' => 'Guest', 'description' => 'View recreation classes and bookings'],
            'recreation.manage' => ['module' => 'Guest', 'description' => 'Schedule classes and book members'],
            'vip.view' => ['module' => 'Guest', 'description' => 'View VIP guest profiles'],
            'vip.manage' => ['module' => 'Guest', 'description' => 'Manage VIP profiles, tiers and notes'],
            'transport.view' => ['module' => 'Guest', 'description' => 'View the fleet and guest trips'],
            'transport.manage' => ['module' => 'Guest', 'description' => 'Manage vehicles and book guest trips'],

            // Hotel PMS (Phase 3 — PMS)
            'pms.rooms.manage' => ['module' => 'PMS', 'description' => 'Manage rooms, room types and rate plans'],
            'pms.reservations.view' => ['module' => 'PMS', 'description' => 'View availability and reservations'],
            'pms.reservations.manage' => ['module' => 'PMS', 'description' => 'Create, change and cancel reservations'],
            'pms.frontdesk.operate' => ['module' => 'PMS', 'description' => 'Check in/out, move rooms and extend stays'],
            'pms.folio.manage' => ['module' => 'PMS', 'description' => 'Post charges and payments to guest folios'],
            'pms.nightaudit.run' => ['module' => 'PMS', 'description' => 'Run the hotel night audit and roll the business date'],
            'housekeeping.operate' => ['module' => 'PMS', 'description' => 'Update room cleaning and inspection status'],

            // Inventory & procurement (Phase 4 — INV, PRC)
            'inventory.view' => ['module' => 'Inventory', 'description' => 'View stock levels, cards and valuation'],
            'inventory.manage' => ['module' => 'Inventory', 'description' => 'Manage items, recipes and stock locations'],
            'inventory.count' => ['module' => 'Inventory', 'description' => 'Perform physical stock counts'],
            'inventory.count.approve' => ['module' => 'Inventory', 'description' => 'Approve count variance and post adjustments'],
            'inventory.transfer' => ['module' => 'Inventory', 'description' => 'Transfer stock between locations'],
            'purchasing.manage' => ['module' => 'Procurement', 'description' => 'Create and approve purchase orders'],
            'purchasing.receive' => ['module' => 'Procurement', 'description' => 'Receive goods against purchase orders'],

            // Finance & control (Phase 5 — FIN, RPT)
            'finance.view' => ['module' => 'Finance', 'description' => 'View the subledger and journals'],
            'finance.periods.manage' => ['module' => 'Finance', 'description' => 'Lock and reopen accounting periods'],
            'finance.payables.manage' => ['module' => 'Finance', 'description' => 'Enter, match and pay supplier invoices'],
            'finance.reports.view' => ['module' => 'Finance', 'description' => 'View and export finance reports'],
            'receivables.view' => ['module' => 'Finance', 'description' => 'View customer invoices and receipts (AR)'],
            'receivables.manage' => ['module' => 'Finance', 'description' => 'Issue AR invoices and record receipts'],
            'treasury.view' => ['module' => 'Finance', 'description' => 'View cash/bank accounts and balances'],
            'treasury.manage' => ['module' => 'Finance', 'description' => 'Manage treasury accounts, movements and transfers'],
            'budget.view' => ['module' => 'Finance', 'description' => 'View budgets and GL variance'],
            'budget.manage' => ['module' => 'Finance', 'description' => 'Create budgets and set budgeted amounts'],
            'assets.view' => ['module' => 'Finance', 'description' => 'View the fixed-asset register and depreciation'],
            'assets.manage' => ['module' => 'Finance', 'description' => 'Register and dispose of fixed assets'],
            'tax.view' => ['module' => 'Finance', 'description' => 'View tax rates and returns'],
            'tax.manage' => ['module' => 'Finance', 'description' => 'Configure tax rates and file returns'],

            // CRM / events / loyalty
            'crm.customers.view' => ['module' => 'CRM', 'description' => 'View guest profiles and history'],
            'crm.customers.manage' => ['module' => 'CRM', 'description' => 'Create, edit and merge guest profiles'],
            'crm.loyalty.manage' => ['module' => 'CRM', 'description' => 'Adjust loyalty points and redeem coupons'],
            'crm.feedback.manage' => ['module' => 'CRM', 'description' => 'Triage and resolve guest feedback'],
            'crm.events.manage' => ['module' => 'Events', 'description' => 'Manage venues and event bookings'],
            'crm.messages.send' => ['module' => 'CRM', 'description' => 'Send guest messages (consent-gated)'],

            // HR & payroll
            'hr.view' => ['module' => 'HR', 'description' => 'View the staff directory and schedule'],
            'hr.manage' => ['module' => 'HR', 'description' => 'Manage employees and work shifts'],
            'hr.payroll.run' => ['module' => 'HR', 'description' => 'Run and view payroll'],

            'workforce.view' => ['module' => 'HR', 'description' => 'View leave requests and the roster'],
            'workforce.manage' => ['module' => 'HR', 'description' => 'Request and decide staff leave'],
            'analytics.view' => ['module' => 'Analytics', 'description' => 'View BI dashboards and GL analytics'],
            // Engineering & maintenance
            'maintenance.view' => ['module' => 'Maintenance', 'description' => 'View the asset register and work orders'],
            'maintenance.manage' => ['module' => 'Maintenance', 'description' => 'Raise, assign and progress maintenance work orders'],
            'maintenance.assets.manage' => ['module' => 'Maintenance', 'description' => 'Register and maintain the engineering asset register'],

            // Laundry & valet
            'laundry.view' => ['module' => 'Laundry', 'description' => 'View laundry and valet orders'],
            'laundry.manage' => ['module' => 'Laundry', 'description' => 'Log and progress laundry and valet orders'],

            // Minibar
            'minibar.view' => ['module' => 'Minibar', 'description' => 'View minibar catalogue and consumption'],
            'minibar.manage' => ['module' => 'Minibar', 'description' => 'Manage minibar items and post consumption'],

            // Concierge & guest requests
            'concierge.view' => ['module' => 'Concierge', 'description' => 'View guest service requests'],
            'concierge.manage' => ['module' => 'Concierge', 'description' => 'Log, assign and complete guest service requests'],

            // Security & incident
            'security.view' => ['module' => 'Security', 'description' => 'View the security/incident log'],
            'security.manage' => ['module' => 'Security', 'description' => 'Log, assign and resolve security incidents'],

            // Food safety (HACCP)
            'food_safety.view' => ['module' => 'Food Safety', 'description' => 'View food-safety (HACCP) checks'],
            'food_safety.manage' => ['module' => 'Food Safety', 'description' => 'Record food-safety checks and corrective actions'],

            // Quality & compliance
            'compliance.view' => ['module' => 'Compliance', 'description' => 'View quality/compliance audits'],
            'compliance.manage' => ['module' => 'Compliance', 'description' => 'Schedule, conduct and score audits'],

            // Sustainability
            'sustainability.view' => ['module' => 'Sustainability', 'description' => 'View sustainability readings'],
            'sustainability.manage' => ['module' => 'Sustainability', 'description' => 'Record utility/ESG readings'],

            // Public site content
            'web.cms.manage' => ['module' => 'Website', 'description' => 'Edit and publish public-site content'],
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
                'permissions' => ['platform.tenants.view', 'billing.view', 'billing.manage', 'platform.health.view', 'platform.modules.view', 'platform.audit.view'],
            ],
            'platform_admin' => [
                'name' => 'Platform Administrator',
                'scope_level' => 'platform',
                'platform' => true,
                'permissions' => [
                    'platform.tenants.view', 'platform.tenants.manage', 'platform.plans.manage',
                    'platform.modules.view', 'platform.modules.manage', 'platform.domains.manage',
                    'platform.health.view', 'platform.audit.view', 'billing.view', 'billing.manage',
                    'platform.masterdata.manage', 'platform.cms.manage',
                    'platform.sales.view', 'platform.sales.manage',
                    'platform.support.view', 'platform.support.manage',
                ],
            ],
            'billing_officer' => [
                'name' => 'Billing Officer',
                'scope_level' => 'platform',
                'platform' => true,
                'permissions' => ['platform.tenants.view', 'billing.view', 'billing.manage', 'platform.health.view'],
            ],
            'sales_officer' => [
                'name' => 'Sales Officer',
                'scope_level' => 'platform',
                'platform' => true,
                'permissions' => ['platform.tenants.view', 'platform.tenants.manage', 'platform.health.view', 'platform.sales.view', 'platform.sales.manage'],
            ],
            'support_officer' => [
                'name' => 'Technical Support Officer',
                'scope_level' => 'platform',
                'platform' => true,
                'permissions' => ['platform.tenants.view', 'platform.health.view', 'platform.audit.view', 'platform.support.view', 'platform.support.manage'],
            ],
            'content_manager' => [
                'name' => 'Content Manager',
                'scope_level' => 'platform',
                'platform' => true,
                'permissions' => ['platform.tenants.view', 'platform.modules.view', 'platform.cms.manage'],
            ],
            'platform_auditor' => [
                'name' => 'Platform Auditor',
                'scope_level' => 'platform',
                'platform' => true,
                'permissions' => ['platform.tenants.view', 'platform.health.view', 'platform.audit.view', 'billing.view'],
            ],
            'tenant_owner' => [
                'name' => 'Tenant Owner',
                'scope_level' => 'tenant',
                'permissions' => [
                    'tenant.settings.manage', 'tenant.roles.manage', 'tenant.users.manage', 'modules.view',
                    'config.view', 'config.publish', 'structure.view', 'structure.manage', 'branding.manage', 'domains.manage',
                    'translations.view', 'translations.edit', 'translations.publish', 'translations.rollback',
                    'billing.view', 'billing.manage',
                    'pos.operate', 'pos.discount', 'pos.void', 'pos.payment', 'pos.refund', 'pos.shift.manage', 'restaurant.floor.manage', 'restaurant.tables.operate', 'restaurant.devices.manage', 'kds.operate',
                    'reservations.view', 'reservations.manage', 'room_service.view', 'room_service.manage', 'bar.view', 'bar.manage', 'delivery.view', 'delivery.manage', 'spa.view', 'spa.manage', 'recreation.view', 'recreation.manage', 'vip.view', 'vip.manage', 'transport.view', 'transport.manage',
                    'pms.rooms.manage', 'pms.reservations.view', 'pms.reservations.manage', 'pms.frontdesk.operate',
                    'pms.folio.manage', 'pms.nightaudit.run', 'housekeeping.operate',
                    'inventory.view', 'inventory.manage', 'inventory.count', 'inventory.count.approve',
                    'inventory.transfer', 'purchasing.manage', 'purchasing.receive',
                    'finance.view', 'finance.periods.manage', 'finance.payables.manage', 'finance.reports.view',
                    'receivables.view', 'receivables.manage', 'treasury.view', 'treasury.manage',
                    'budget.view', 'budget.manage',
                    'assets.view', 'assets.manage', 'tax.view', 'tax.manage',
                    'crm.customers.view', 'crm.customers.manage', 'crm.loyalty.manage', 'crm.feedback.manage', 'crm.events.manage', 'crm.messages.send',
                    'hr.view', 'hr.manage', 'hr.payroll.run', 'workforce.view', 'workforce.manage', 'analytics.view', 'web.cms.manage',
                    'support.view', 'support.manage',
                    'maintenance.view', 'maintenance.manage', 'maintenance.assets.manage',
                    'laundry.view', 'laundry.manage',
                    'minibar.view', 'minibar.manage', 'concierge.view', 'concierge.manage',
                    'security.view', 'security.manage',
                    'food_safety.view', 'food_safety.manage', 'compliance.view', 'compliance.manage', 'sustainability.view', 'sustainability.manage',
                ],
            ],
            'manager' => [
                'name' => 'Manager',
                'scope_level' => 'property',
                'permissions' => [
                    'config.view', 'structure.view', 'structure.manage', 'tenant.users.manage', 'translations.view', 'branding.manage', 'modules.view',
                    'pos.operate', 'pos.discount', 'pos.void', 'pos.payment', 'pos.refund', 'pos.shift.manage', 'restaurant.floor.manage', 'restaurant.tables.operate', 'restaurant.devices.manage', 'kds.operate',
                    'reservations.view', 'reservations.manage', 'room_service.view', 'room_service.manage', 'bar.view', 'bar.manage', 'delivery.view', 'delivery.manage', 'spa.view', 'spa.manage', 'recreation.view', 'recreation.manage', 'vip.view', 'vip.manage', 'transport.view', 'transport.manage',
                    'pms.rooms.manage', 'pms.reservations.view', 'pms.reservations.manage', 'pms.frontdesk.operate',
                    'pms.folio.manage', 'pms.nightaudit.run', 'housekeeping.operate',
                    'inventory.view', 'inventory.manage', 'inventory.count', 'inventory.count.approve',
                    'inventory.transfer', 'purchasing.manage', 'purchasing.receive',
                    'finance.reports.view',
                    'crm.customers.view', 'crm.customers.manage', 'crm.loyalty.manage', 'crm.feedback.manage', 'crm.events.manage', 'crm.messages.send',
                    'hr.view', 'hr.manage', 'hr.payroll.run', 'workforce.view', 'workforce.manage', 'analytics.view', 'web.cms.manage',
                    'support.view', 'support.manage',
                    'maintenance.view', 'maintenance.manage', 'maintenance.assets.manage',
                    'laundry.view', 'laundry.manage',
                    'minibar.view', 'minibar.manage', 'concierge.view', 'concierge.manage',
                    'security.view', 'security.manage',
                    'food_safety.view', 'food_safety.manage', 'compliance.view', 'compliance.manage', 'sustainability.view', 'sustainability.manage',
                ],
            ],
            'front_desk' => ['name' => 'Front Desk / Reservations', 'scope_level' => 'property', 'permissions' => [
                'pms.reservations.view', 'pms.reservations.manage', 'pms.frontdesk.operate', 'pms.folio.manage',
                'crm.customers.view', 'crm.customers.manage', 'crm.loyalty.manage', 'crm.events.manage',
                'concierge.view', 'concierge.manage', 'minibar.view', 'minibar.manage',
            ]],
            'waiter' => ['name' => 'Waiter', 'scope_level' => 'outlet', 'permissions' => ['pos.operate', 'restaurant.tables.operate']],
            'cashier' => ['name' => 'Cashier', 'scope_level' => 'outlet', 'permissions' => ['pos.operate', 'pos.payment', 'pos.shift.manage', 'restaurant.tables.operate']],
            'kitchen' => ['name' => 'Kitchen / Bar', 'scope_level' => 'outlet', 'permissions' => ['kds.operate']],
            'housekeeping' => ['name' => 'Housekeeping / Maintenance', 'scope_level' => 'property', 'permissions' => ['housekeeping.operate', 'maintenance.view', 'maintenance.manage', 'laundry.view', 'laundry.manage']],
            'storekeeper' => ['name' => 'Storekeeper', 'scope_level' => 'tenant', 'permissions' => [
                'inventory.view', 'inventory.manage', 'inventory.count', 'inventory.transfer', 'purchasing.receive',
            ]],
            'purchasing' => ['name' => 'Purchasing', 'scope_level' => 'tenant', 'permissions' => [
                'inventory.view', 'purchasing.manage', 'purchasing.receive',
            ]],
            'finance' => ['name' => 'Finance / Accountant', 'scope_level' => 'tenant', 'permissions' => [
                'finance.view', 'finance.periods.manage', 'finance.payables.manage', 'finance.reports.view',
                'receivables.view', 'receivables.manage', 'treasury.view', 'treasury.manage',
                'budget.view', 'budget.manage', 'assets.view', 'assets.manage', 'tax.view', 'tax.manage',
                'billing.view', 'inventory.view',
            ]],
            'hr' => ['name' => 'HR', 'scope_level' => 'tenant', 'permissions' => ['hr.view', 'hr.manage', 'hr.payroll.run', 'workforce.view', 'workforce.manage']],
            'auditor' => ['name' => 'Auditor', 'scope_level' => 'tenant', 'permissions' => ['config.view', 'translations.view', 'finance.view', 'finance.reports.view']],
        ];
    }
}
