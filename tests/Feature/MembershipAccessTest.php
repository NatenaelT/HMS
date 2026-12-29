<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Tenancy\Models\Membership;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * AT-13 / SRS §3.1 / NFR-03 — the host selects a tenant, but access requires an
 * active membership AND the permission. Host is never authorization.
 */
class MembershipAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_tenant_owner_can_open_the_translation_editor(): void
    {
        $owner = User::where('email', 'owner@addisgrand.test')->first();

        $this->actingAs($owner)
            ->get('http://addisgrand.betanor.et/translations')
            ->assertOk();
    }

    public function test_non_member_is_forbidden(): void
    {
        // The café owner has no membership in the hotel tenant.
        $outsider = User::where('email', 'owner@lalibelacafe.test')->first();

        $this->actingAs($outsider)
            ->get('http://addisgrand.betanor.et/translations')
            ->assertForbidden();
    }

    public function test_disabled_membership_is_forbidden(): void
    {
        $user = User::create(['name' => 'Temp', 'email' => 'temp@addisgrand.test', 'password' => Hash::make('password')]);
        $tenant = Tenant::where('slug', 'addisgrand')->first();
        Membership::create(['user_id' => $user->id, 'tenant_id' => $tenant->id, 'status' => 'disabled']);

        $this->actingAs($user)
            ->get('http://addisgrand.betanor.et/translations')
            ->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('http://addisgrand.betanor.et/translations')->assertRedirect('/login');
    }
}
