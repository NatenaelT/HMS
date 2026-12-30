<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Spec §38/§39 — the platform console groups navigation (Products, Billing,
 * Sales CRM, Support, Integrations, Reports, Administration) and the tenant
 * console surfaces the Phase 2 account items (Add-ons, Support).
 */
class NavigationGroupsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_platform_nav_is_grouped_with_phase_2_destinations(): void
    {
        $admin = User::where('email', 'platform@betanor.test')->firstOrFail();
        $html = $this->actingAs($admin)->get('http://hospitality-admin.betanor.et/platform/tenants')
            ->assertOk()->getContent();

        foreach (['Products', 'Billing', 'Sales CRM', 'Support', 'Integrations', 'Reports', 'Administration'] as $group) {
            $this->assertStringContainsString('>'.$group.'</div>', $html, "Missing nav group: {$group}");
        }

        // New Phase 2 destinations are linked.
        $this->assertStringContainsString(route('platform.sales'), $html);
        $this->assertStringContainsString(route('platform.support'), $html);
        $this->assertStringContainsString(route('platform.billing.dashboard'), $html);
        $this->assertStringContainsString(route('platform.integrations.chapa'), $html);
    }

    public function test_tenant_nav_surfaces_addons_and_support(): void
    {
        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $html = $this->actingAs($owner)->get('http://addisgrand.betanor.et/')
            ->assertOk()->getContent();

        $this->assertStringContainsString(route('addons.index'), $html);
        $this->assertStringContainsString(route('support.index'), $html);
    }
}
