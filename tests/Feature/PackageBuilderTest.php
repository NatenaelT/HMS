<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\CapacityMeter;
use App\Domain\Commercial\Models\Feature;
use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\PackageBuilder;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * No-code subscription package builder (brief §9). Covers package creation with
 * modules + capacity, publishing, immutable published versions (contract
 * stability), duplication and cross-privilege protection (AT-04, AT-05, AT-22).
 */
class PackageBuilderTest extends TestCase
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

    private function tenantOwner(): User
    {
        return User::where('email', 'owner@addisgrand.test')->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function packagePayload(array $overrides = []): array
    {
        $pos = Feature::where('key', 'pos')->firstOrFail();
        $kds = Feature::where('key', 'kds')->firstOrFail();
        $rooms = CapacityMeter::where('key', 'rooms')->firstOrFail();

        return array_merge([
            'key' => 'boutique_hotel',
            'name' => 'Boutique Hotel',
            'description' => 'For small independent hotels.',
            'sort_order' => 5,
            'target_business_types' => ['hotel', 'guesthouse'],
            'currency' => 'etb',
            'billing_period' => 'monthly',
            'price' => '1500.00',
            'quarterly_price' => '4200.00',
            'annual_price' => '15000.00',
            'setup_fee' => '500.00',
            'trial_days' => 14,
            'grace_days' => 7,
            'premium_support' => '1',
            'included_feature_ids' => [$pos->id],
            'optional_feature_ids' => [$kds->id],
            'limits' => [$rooms->id => ['soft' => 20, 'hard' => 25]],
        ], $overrides);
    }

    public function test_admin_creates_a_package_with_modules_and_capacity_priced_in_minor_units(): void
    {
        $this->actingAs($this->admin())
            ->post($this->adminBase.'/platform/packages', $this->packagePayload())
            ->assertRedirect();

        $plan = Plan::where('key', 'boutique_hotel')->firstOrFail();
        $this->assertSame(['hotel', 'guesthouse'], $plan->target_business_types);

        $version = $plan->latestVersion();
        $this->assertSame(1, $version->version);
        $this->assertSame('draft', $version->state);
        $this->assertSame(150000, $version->price_minor);   // 1500.00 → minor units
        $this->assertSame(420000, $version->quarterly_price_minor);
        $this->assertSame(1500000, $version->annual_price_minor);
        $this->assertSame(50000, $version->setup_fee_minor);
        $this->assertSame('ETB', $version->currency);
        $this->assertTrue($version->premium_support);

        // Included vs optional modules recorded on the pivot.
        $this->assertSame(['pos'], $version->includedFeatures()->pluck('key')->all());
        $this->assertSame(['kds'], $version->optionalFeatures()->pluck('key')->all());

        // Capacity limit stored and enforceable.
        $limit = $version->limits()->first();
        $this->assertSame(20, $limit->soft_limit);
        $this->assertSame(25, $limit->hard_limit);
    }

    public function test_draft_can_be_published_and_becomes_current(): void
    {
        $this->actingAs($this->admin())->post($this->adminBase.'/platform/packages', $this->packagePayload())->assertRedirect();
        $plan = Plan::where('key', 'boutique_hotel')->firstOrFail();
        $version = $plan->latestVersion();

        $this->actingAs($this->admin())
            ->post($this->adminBase."/platform/packages/{$plan->id}/versions/{$version->id}/publish")
            ->assertRedirect();

        $this->assertSame('published', $version->fresh()->state);
        $this->assertNotNull($version->fresh()->effective_at);
        $this->assertTrue($plan->fresh()->currentPublishedVersion()->is($version));
    }

    public function test_published_versions_are_immutable_so_contracts_do_not_change(): void
    {
        $builder = app(PackageBuilder::class);
        $this->actingAs($this->admin())->post($this->adminBase.'/platform/packages', $this->packagePayload())->assertRedirect();
        $plan = Plan::where('key', 'boutique_hotel')->firstOrFail();
        $v1 = $plan->latestVersion();

        // Publish v1, then open a new draft v2 and change its price.
        $builder->publish($v1);
        $this->actingAs($this->admin())->post($this->adminBase."/platform/packages/{$plan->id}/new-version")->assertRedirect();
        $v2 = $plan->fresh()->latestVersion();
        $this->assertSame(2, $v2->version);
        $this->assertTrue($v2->isDraft());

        $this->actingAs($this->admin())
            ->put($this->adminBase."/platform/packages/{$plan->id}/versions/{$v2->id}", $this->packagePayload(['price' => '1999.00']))
            ->assertRedirect();

        // v1 (the contracted version) is untouched; v2 carries the new price.
        $this->assertSame(150000, $v1->fresh()->price_minor);
        $this->assertSame('published', $v1->fresh()->state);
        $this->assertSame(199900, $v2->fresh()->price_minor);

        // Editing the published v1 is refused.
        $this->actingAs($this->admin())
            ->get($this->adminBase."/platform/packages/{$plan->id}/versions/{$v1->id}/edit")
            ->assertForbidden();
        $this->actingAs($this->admin())
            ->put($this->adminBase."/platform/packages/{$plan->id}/versions/{$v1->id}", $this->packagePayload(['price' => '1.00']))
            ->assertForbidden();
        $this->assertSame(150000, $v1->fresh()->price_minor);
    }

    public function test_duplicate_creates_an_inactive_draft_copy_with_cloned_modules(): void
    {
        $this->actingAs($this->admin())->post($this->adminBase.'/platform/packages', $this->packagePayload())->assertRedirect();
        $plan = Plan::where('key', 'boutique_hotel')->firstOrFail();

        $this->actingAs($this->admin())->post($this->adminBase."/platform/packages/{$plan->id}/duplicate")->assertRedirect();

        $copy = Plan::where('key', 'boutique_hotel_copy')->firstOrFail();
        $this->assertFalse($copy->is_active);
        $copyVersion = $copy->latestVersion();
        $this->assertTrue($copyVersion->isDraft());
        $this->assertSame(['pos'], $copyVersion->includedFeatures()->pluck('key')->all());
        $this->assertSame(['kds'], $copyVersion->optionalFeatures()->pluck('key')->all());
    }

    public function test_duplicate_key_is_rejected(): void
    {
        $this->actingAs($this->admin())->post($this->adminBase.'/platform/packages', $this->packagePayload())->assertRedirect();
        $this->actingAs($this->admin())
            ->from($this->adminBase.'/platform/packages/create')
            ->post($this->adminBase.'/platform/packages', $this->packagePayload())
            ->assertSessionHasErrors('key');
    }

    public function test_builder_pages_render(): void
    {
        $this->actingAs($this->admin())->get($this->adminBase.'/platform/packages')->assertOk()->assertSee('Subscription packages');
        $this->actingAs($this->admin())->get($this->adminBase.'/platform/packages/create')->assertOk()->assertSee('New package');

        $this->actingAs($this->admin())->post($this->adminBase.'/platform/packages', $this->packagePayload())->assertRedirect();
        $plan = Plan::where('key', 'boutique_hotel')->firstOrFail();
        $this->actingAs($this->admin())->get($this->adminBase.'/platform/packages/'.$plan->id)->assertOk()->assertSee('Boutique Hotel');
        $this->actingAs($this->admin())->get($this->adminBase.'/platform/packages/'.$plan->id.'/versions/'.$plan->latestVersion()->id.'/edit')->assertOk()->assertSee('Edit draft');
    }

    public function test_tenant_user_cannot_build_packages(): void
    {
        $this->actingAs($this->tenantOwner())->get($this->adminBase.'/platform/packages/create')->assertForbidden();
        $this->actingAs($this->tenantOwner())
            ->post($this->adminBase.'/platform/packages', $this->packagePayload(['key' => 'sneaky_pkg']))
            ->assertForbidden();
        $this->assertDatabaseMissing('plans', ['key' => 'sneaky_pkg']);
    }
}
