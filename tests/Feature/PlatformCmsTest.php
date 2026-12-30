<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Platform\Models\PlatformCmsPage;
use App\Domain\Platform\PlatformCmsService;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Platform marketing CMS (brief §15): commercial-site pages with
 * draft/publish/unpublish/rollback, managed by platform staff.
 */
class PlatformCmsTest extends TestCase
{
    use RefreshDatabase;

    private PlatformCmsService $cms;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->cms = app(PlatformCmsService::class);
    }

    private function staff(): User
    {
        return User::where('is_platform_staff', true)->firstOrFail();
    }

    public function test_core_pages_are_seeded_and_published(): void
    {
        $home = $this->cms->resolvePublished('home', 'en');
        $this->assertNotNull($home);
        $this->assertTrue($home->isPublished());
    }

    public function test_draft_edit_is_not_public_until_published_then_rolls_back(): void
    {
        $page = $this->cms->resolvePublished('about', 'en');
        $original = $page->published_body;

        // Draft edit: public (published_body) unchanged until re-published.
        $this->cms->save('about', 'en', ['title' => $page->title, 'body' => 'NEW DRAFT COPY']);
        $page->refresh();
        $this->assertTrue($page->hasUnpublishedChanges());
        $this->assertSame($original, $this->cms->resolvePublished('about', 'en')->published_body);

        // Rollback restores the working copy to the published snapshot.
        $this->cms->rollback($page);
        $this->assertSame($original, $page->fresh()->body);

        // Publishing promotes the working copy to public.
        $this->cms->save('about', 'en', ['title' => $page->title, 'body' => 'FINAL COPY']);
        $this->cms->publish(PlatformCmsPage::where('slug', 'about')->where('locale', 'en')->first());
        $this->assertSame('FINAL COPY', $this->cms->resolvePublished('about', 'en')->published_body);
    }

    public function test_console_renders_and_staff_can_save_a_draft(): void
    {
        $admin = $this->staff();

        $this->actingAs($admin)->get('http://hospitality-admin.betanor.et/platform/cms')->assertOk()->assertSee('Website content');

        $this->actingAs($admin)->post('http://hospitality-admin.betanor.et/platform/cms', [
            'slug' => 'faq', 'locale' => 'en', 'title' => 'FAQs', 'body' => 'Common questions.',
        ])->assertRedirect();

        $this->assertDatabaseHas('platform_cms_pages', ['slug' => 'faq', 'locale' => 'en', 'status' => 'draft']);
    }

    public function test_non_staff_cannot_manage_cms(): void
    {
        $user = User::create(['name' => 'Nobody', 'email' => 'nobody@example.test', 'password' => Hash::make('password'), 'is_platform_staff' => false]);

        $this->actingAs($user)->get('http://hospitality-admin.betanor.et/platform/cms')->assertForbidden();
    }
}
