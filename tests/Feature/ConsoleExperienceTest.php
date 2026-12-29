<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The Betanor-branded console/public experience: a welcoming public site for
 * guests, a real dashboard for signed-in staff, opt-in help, and logout that
 * works on every host.
 */
class ConsoleExperienceTest extends TestCase
{
    use RefreshDatabase;

    private string $tenantHost = 'http://hotel.betanor.et';

    private string $adminHost = 'http://hospitality-admin.betanor.et';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_guest_on_a_tenant_host_sees_a_welcoming_public_site(): void
    {
        $this->get($this->tenantHost.'/')
            ->assertOk()
            ->assertSee('Book a stay')
            ->assertSee('Always Welcome, Always Ready.');
    }

    public function test_signed_in_owner_sees_the_dashboard_and_can_reach_logout(): void
    {
        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();

        $this->actingAs($owner)->get($this->tenantHost.'/')
            ->assertOk()
            ->assertSee('Jump back in')
            ->assertSee('Team members')
            // Logout is reachable from the shell (topbar account menu + sidebar).
            ->assertSee(route('logout'));
    }

    public function test_help_is_hidden_until_invoked(): void
    {
        $admin = User::where('email', 'platform@betanor.test')->firstOrFail();

        $html = $this->actingAs($admin)->get($this->adminHost.'/platform/tenants')
            ->assertOk()
            ->assertSee('data-help-toggle', false) // a Help control exists
            ->getContent();

        // The help panel ships hidden and is NOT open by default.
        $this->assertStringContainsString('data-help hidden', $html);
        $this->assertStringNotContainsString('data-help open', $html);
    }

    public function test_logout_works_and_clears_the_session_on_the_tenant_host(): void
    {
        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();

        $this->actingAs($owner)
            ->post($this->tenantHost.'/logout')
            ->assertRedirect();

        $this->assertGuest();
    }

    public function test_logout_works_on_the_platform_host(): void
    {
        $admin = User::where('email', 'platform@betanor.test')->firstOrFail();

        $this->actingAs($admin)
            ->post($this->adminHost.'/logout')
            ->assertRedirect();

        $this->assertGuest();
    }
}
