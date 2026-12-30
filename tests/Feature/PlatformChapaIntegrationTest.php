<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Spec §13 — Chapa gateway administration. Authorised platform staff see
 * integration status and masked credentials (never the full secret); tenant
 * users are denied; the safe actions run without processing money.
 */
class PlatformChapaIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private string $adminBase = 'http://hospitality-admin.betanor.et';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function admin(): User
    {
        return User::where('email', 'platform@betanor.test')->firstOrFail();
    }

    public function test_page_shows_status_and_masks_the_secret(): void
    {
        config([
            'betanor.chapa.driver' => 'test',
            'betanor.chapa.secret_key' => 'sk_test_DONOTSHOW_WXYZ',
            'betanor.chapa.webhook_secret' => 'whsec_DONOTSHOW',
        ]);

        $this->actingAs($this->admin())->get($this->adminBase.'/platform/integrations/chapa')
            ->assertOk()
            ->assertSee('Chapa payment integration')
            ->assertSee('WXYZ')                     // masked tail only
            ->assertDontSee('sk_test_DONOTSHOW_WXYZ') // never the full secret
            ->assertDontSee('whsec_DONOTSHOW');       // webhook secret never rendered
    }

    public function test_tenant_user_is_denied(): void
    {
        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $this->actingAs($owner)->get($this->adminBase.'/platform/integrations/chapa')->assertForbidden();
    }

    public function test_connectivity_check_and_retry_run_without_money(): void
    {
        config(['betanor.chapa.driver' => 'simulator']);

        $this->actingAs($this->admin())
            ->post($this->adminBase.'/platform/integrations/chapa/test')
            ->assertRedirect();

        $this->actingAs($this->admin())
            ->post($this->adminBase.'/platform/integrations/chapa/retry')
            ->assertRedirect();
    }
}
