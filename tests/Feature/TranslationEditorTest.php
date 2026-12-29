<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Localization\Exceptions\TranslationEditorException;
use App\Domain\Localization\Models\BaseTranslationKey;
use App\Domain\Localization\Models\BaseTranslationValue;
use App\Domain\Localization\TranslationEditor;
use App\Domain\Localization\TranslationResolver;
use Database\Seeders\BaseTranslationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * AT-23 / LOC-04/05 — a tenant's published Amharic override is isolated from
 * other tenants and the base; rollback restores an earlier version; protected
 * and unknown keys are rejected; missing locale falls back to English.
 */
class TranslationEditorTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private TranslationEditor $editor;

    private TranslationResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(BaseTranslationSeeder::class);
        $this->editor = app(TranslationEditor::class);
        $this->resolver = app(TranslationResolver::class);
    }

    public function test_override_is_isolated_to_the_publishing_tenant(): void
    {
        $a = $this->makeTenant('alpha');
        $b = $this->makeTenant('beta');

        $draft = $this->editor->createDraft($a, 'am');
        $this->editor->putEntry($draft, 'home.welcome', 'የአልፋ ሰላምታ');
        $this->editor->publish($draft);

        $this->assertSame('የአልፋ ሰላምታ', $this->resolver->get($a, 'am', 'home.welcome'));
        // Tenant B is untouched: still the reviewed base Amharic value.
        $this->assertSame('እንኳን ደህና መጡ', $this->resolver->get($b, 'am', 'home.welcome'));
    }

    public function test_rollback_restores_an_earlier_published_version(): void
    {
        $a = $this->makeTenant('alpha');

        $v1 = $this->editor->createDraft($a, 'am');
        $this->editor->putEntry($v1, 'home.welcome', 'ስሪት አንድ');
        $this->editor->publish($v1);

        $v2 = $this->editor->createDraft($a, 'am');
        $this->editor->putEntry($v2, 'home.welcome', 'ስሪት ሁለት');
        $this->editor->publish($v2);

        $this->assertSame('ስሪት ሁለት', $this->resolver->get($a, 'am', 'home.welcome'));

        $this->editor->rollbackTo($a, 'am', $v1->version);

        $this->assertSame('ስሪት አንድ', $this->resolver->get($a, 'am', 'home.welcome'));
    }

    public function test_protected_and_unknown_keys_are_rejected(): void
    {
        $a = $this->makeTenant('alpha');
        $draft = $this->editor->createDraft($a, 'am');

        try {
            $this->editor->putEntry($draft, 'system.currency_code', 'BIRR');
            $this->fail('Protected key should be rejected.');
        } catch (TranslationEditorException $e) {
            $this->assertStringContainsString('protected', $e->getMessage());
        }

        $this->expectException(TranslationEditorException::class);
        $this->editor->putEntry($draft, 'does.not.exist', 'x');
    }

    public function test_missing_locale_value_falls_back_to_english(): void
    {
        $a = $this->makeTenant('alpha');

        // A key that exists only in English.
        $key = BaseTranslationKey::create(['key' => 'reports.title', 'module' => 'Reports', 'is_protected' => false]);
        BaseTranslationValue::create(['base_translation_key_id' => $key->id, 'locale' => 'en', 'value' => 'Reports']);

        $this->assertSame('Reports', $this->resolver->get($a, 'am', 'reports.title'));
    }
}
