<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Platform\MasterDataService;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Platform master data (brief §27): platform-global reference catalogues with
 * EN + Amharic labels and active flags, managed by platform staff only.
 */
class MasterDataTest extends TestCase
{
    use RefreshDatabase;

    private MasterDataService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->service = app(MasterDataService::class);
    }

    private function superAdmin(): User
    {
        return User::where('is_platform_staff', true)->firstOrFail();
    }

    public function test_seeded_catalogues_are_present(): void
    {
        $this->assertNotEmpty($this->service->items('business_category'));
        $this->assertTrue($this->service->items('currency')->contains('code', 'ETB'));
        $this->assertTrue($this->service->items('language')->contains('code', 'am'));
    }

    public function test_unknown_catalogue_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->items('not_a_catalog');
    }

    public function test_create_generates_a_unique_code_and_keeps_amharic(): void
    {
        $a = $this->service->create('service_category', ['label' => 'Laundry', 'label_am' => 'ልብስ ማጠቢያ']);
        $b = $this->service->create('service_category', ['label' => 'Laundry']); // same label -> unique code

        $this->assertSame('laundry', $a->code);
        $this->assertNotSame($a->code, $b->code);
        $this->assertSame('ልብስ ማጠቢያ', $a->label_am);
    }

    public function test_item_can_be_updated_and_deleted(): void
    {
        $item = $this->service->create('document_type', ['label' => 'Passport']);
        $this->service->update($item, ['label' => 'Passport (intl)', 'is_active' => false]);
        $this->assertDatabaseHas('master_data_items', ['id' => $item->id, 'label' => 'Passport (intl)', 'is_active' => false]);

        $this->service->delete($item);
        $this->assertDatabaseMissing('master_data_items', ['id' => $item->id]);
    }

    public function test_console_renders_and_staff_can_add_an_item(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)
            ->get('http://hospitality-admin.betanor.et/platform/master-data?catalog=tax_category')
            ->assertOk()
            ->assertSee('Master data');

        $this->actingAs($admin)
            ->post('http://hospitality-admin.betanor.et/platform/master-data/tax_category', ['label' => 'Tourism levy 2%'])
            ->assertRedirect();

        $this->assertDatabaseHas('master_data_items', ['catalog' => 'tax_category', 'label' => 'Tourism levy 2%']);
    }

    public function test_non_staff_cannot_access(): void
    {
        $user = User::create(['name' => 'Nobody', 'email' => 'nobody@example.test', 'password' => Hash::make('password'), 'is_platform_staff' => false]);

        $this->actingAs($user)
            ->get('http://hospitality-admin.betanor.et/platform/master-data')
            ->assertForbidden();
    }
}
