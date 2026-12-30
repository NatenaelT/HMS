<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Notifications\Models\AppNotification;
use App\Domain\Notifications\NotificationComposer;
use App\Domain\Notifications\NotificationService;
use App\Domain\Notifications\NotificationTemplates;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Spec §33 — bilingual (EN/AM) notification templates for Phase 2 events, with
 * placeholder interpolation, English fallback and per-tenant locale delivery.
 */
class NotificationTemplatesTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private function composer(): NotificationComposer
    {
        return app(NotificationComposer::class);
    }

    public function test_every_event_has_both_locales(): void
    {
        $this->assertGreaterThanOrEqual(17, count(NotificationTemplates::keys()));

        foreach (NotificationTemplates::all() as $event => $byLocale) {
            foreach (['en', 'am'] as $locale) {
                $this->assertArrayHasKey($locale, $byLocale, "{$event} missing {$locale}");
                $this->assertNotSame('', trim($byLocale[$locale]['title']));
                $this->assertNotSame('', trim($byLocale[$locale]['body']));
            }
        }
    }

    public function test_renders_english_and_amharic_with_placeholders(): void
    {
        $en = $this->composer()->render('subscription.activated', 'en', ['plan' => 'Restaurant Pro']);
        $this->assertSame('Subscription activated', $en['title']);
        $this->assertStringContainsString('Restaurant Pro', $en['body']);

        $am = $this->composer()->render('subscription.activated', 'am', ['plan' => 'Restaurant Pro']);
        $this->assertSame('ምዝገባ ነቅቷል', $am['title']);
        $this->assertStringContainsString('Restaurant Pro', $am['body']);
        // The Amharic body is genuinely different copy, not the English string.
        $this->assertNotSame($en['body'], $am['body']);
    }

    public function test_unknown_locale_falls_back_to_english(): void
    {
        $fr = $this->composer()->render('payment.received', 'fr', ['amount' => '1,200.00 ETB']);
        $this->assertSame('Payment received', $fr['title']);
        $this->assertStringContainsString('1,200.00 ETB', $fr['body']);
    }

    public function test_unknown_event_throws(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->composer()->render('does.not.exist', 'en');
    }

    public function test_tenant_members_notified_in_tenant_locale(): void
    {
        $this->seed(DatabaseSeeder::class);
        $tenant = $this->makeTenant('amharic-co', ['default_locale' => 'am']);
        $this->makeMember($tenant, 'tenant_owner', 'owner@amharic-co.test');

        $count = app(NotificationService::class)->notifyTenantMembersTemplated(
            $tenant, 'receipt.issued', ['reference' => 'RCP-1', 'amount' => '500.00 ETB'],
        );

        $this->assertGreaterThanOrEqual(1, $count);
        $note = AppNotification::where('tenant_id', $tenant->id)->where('type', 'receipt.issued')->latest()->first();
        $this->assertNotNull($note);
        $this->assertSame('ደረሰኝ ተሰጥቷል', $note->title); // Amharic title
        $this->assertStringContainsString('RCP-1', $note->body);
    }
}
