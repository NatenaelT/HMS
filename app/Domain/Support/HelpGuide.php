<?php

declare(strict_types=1);

namespace App\Domain\Support;

use App\Domain\Access\AccessManager;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

/**
 * Embedded, role-aware help & support (ADM, usability). Each screen declares a
 * help "area"; this service returns the guidance that matches the signed-in
 * user's effective role, so a front-desk agent, a cashier, a manager and a
 * super-admin each see advice relevant to what they can actually do.
 *
 * Content is static and safe to show to anyone with access to the screen; it
 * never leaks another tenant's data.
 */
final class HelpGuide
{
    public function __construct(
        private readonly AccessManager $access,
        private readonly TenantContext $context,
    ) {}

    /**
     * Resolve the role label used to pick guidance for the current user.
     * Platform staff always resolve to "superadmin"; within a tenant we infer a
     * role from the broadest permission the user holds.
     */
    public function roleFor(?User $user, ?Tenant $tenant = null): string
    {
        if ($user === null) {
            return 'guest';
        }

        if ($user->is_platform_staff) {
            return 'superadmin';
        }

        $tenant ??= $this->context->tenant();
        if ($tenant === null) {
            return 'member';
        }

        $allows = fn (string $p) => $this->access->tenantAllows($user, $tenant, $p);

        return match (true) {
            $allows('billing.manage'), $allows('tenant.admin') => 'owner',
            $allows('finance.view'), $allows('hr.view'), $allows('inventory.view') => 'manager',
            $allows('pos.operate') => 'cashier',
            $allows('pms.frontdesk.operate'), $allows('pms.reservations.view') => 'frontdesk',
            default => 'member',
        };
    }

    /**
     * @return array{title: string, role: string, tips: array<int, string>, support: string}|null
     */
    public function for(string $area, ?User $user, ?Tenant $tenant = null): ?array
    {
        $role = $this->roleFor($user, $tenant);
        $content = self::content()[$area] ?? null;

        if ($content === null) {
            return null;
        }

        $tips = $content['tips'][$role] ?? $content['tips']['default'] ?? [];

        if ($tips === []) {
            return null;
        }

        return [
            'title' => $content['title'],
            'role' => $role,
            'tips' => $tips,
            'support' => $content['support'] ?? self::defaultSupport(),
        ];
    }

    public static function roleLabel(string $role): string
    {
        return [
            'superadmin' => 'Super-admin',
            'owner' => 'Owner',
            'manager' => 'Manager',
            'cashier' => 'Cashier',
            'frontdesk' => 'Front desk',
            'member' => 'Team member',
            'guest' => 'Guest',
        ][$role] ?? ucfirst($role);
    }

    private static function defaultSupport(): string
    {
        return 'Need a hand? Email support@betanor.et — we usually reply within a few hours.';
    }

    /**
     * @return array<string, array{title: string, support?: string, tips: array<string, array<int, string>>}>
     */
    private static function content(): array
    {
        return [
            'platform.tenants' => [
                'title' => 'Managing tenants',
                'tips' => [
                    'superadmin' => [
                        'Each tenant is one hotel or restaurant business with its own data, brand and users.',
                        'Use <strong>New tenant</strong> to onboard a business — it creates the owner login, subdomain and subscription in one step.',
                        'Suspend a tenant to block access without deleting its data; a tenant must be suspended before it can be deleted.',
                    ],
                    'default' => [
                        'This is the control-plane directory of every business on the platform.',
                    ],
                ],
            ],
            'platform.tenant.create' => [
                'title' => 'Onboarding a new tenant',
                'tips' => [
                    'superadmin' => [
                        'The <strong>subdomain</strong> is how customers reach the tenant (e.g. <code>name.betanor.et</code>). It is permanent, so choose carefully.',
                        'The owner you enter here gets a login and the full owner role for the new business.',
                        'Pick a plan now to activate the subscription immediately, or leave it blank and assign one later.',
                    ],
                    'default' => [],
                ],
            ],
            'platform.tenant.show' => [
                'title' => 'Tenant details',
                'tips' => [
                    'superadmin' => [
                        'Change the subscription plan at any time — it takes effect right away.',
                        'Edit updates the business profile; the subdomain cannot be changed once set.',
                        'Branding and custom domains for this tenant are managed from their own screens.',
                    ],
                    'default' => [],
                ],
            ],
            'platform.plans' => [
                'title' => 'Plans & pricing',
                'tips' => [
                    'superadmin' => [
                        'Plans define what features and limits a subscription grants.',
                        'Prices are stored in minor units (cents) to avoid rounding errors.',
                        'Assign a plan to a business from its tenant page.',
                    ],
                    'default' => [
                        'These are the subscription plans offered on the platform.',
                    ],
                ],
            ],
            'platform.health' => [
                'title' => 'Platform health',
                'tips' => [
                    'superadmin' => [
                        'A quick read on the whole platform: tenants, subscriptions, domain pipeline and recent billing.',
                        'Watch for domains stuck in <em>dns_pending</em> or <em>tls_pending</em> — they need DNS or certificate action.',
                    ],
                    'default' => [],
                ],
            ],
            'billing' => [
                'title' => 'Your subscription',
                'tips' => [
                    'owner' => [
                        'Pick the plan that fits your business and complete checkout to activate it.',
                        'Payment is handled securely by Chapa — a browser return is never treated as proof of payment; we confirm with Chapa directly.',
                        'Your current plan and renewal date are shown at the top of this page.',
                    ],
                    'default' => [
                        'Only an owner can change the subscription for this business.',
                    ],
                ],
            ],
        ];
    }
}
