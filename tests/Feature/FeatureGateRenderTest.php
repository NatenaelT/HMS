<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A console page whose feature is not in the tenant's plan must render a clean
 * 403 "not in your plan" page, never a 500. (Regression: CRM required the
 * `loyalty` feature and threw an unhandled FeatureNotEntitledException.)
 */
class FeatureGateRenderTest extends TestCase
{
    use RefreshDatabase;

    public function test_feature_gated_page_renders_friendly_403(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();

        $resp = $this->actingAs($owner)->get('http://addisgrand.betanor.et/crm');

        $resp->assertStatus(403);
        $resp->assertSee('Not in your current plan');
    }

    public function test_feature_gate_returns_json_403_for_api_clients(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();

        $resp = $this->actingAs($owner)
            ->getJson('http://addisgrand.betanor.et/crm');

        $resp->assertStatus(403)->assertJsonPath('feature', 'loyalty');
    }
}
