<?php

declare(strict_types=1);

namespace App\Domain\Localization;

use App\Domain\Access\Audit;
use App\Domain\Localization\Exceptions\TranslationEditorException;
use App\Domain\Localization\Models\BaseTranslationKey;
use App\Domain\Localization\Models\TenantTranslationEntry;
use App\Domain\Localization\Models\TenantTranslationVersion;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Tenant translation lifecycle: draft -> publish -> rollback, fully versioned
 * and non-destructive. A tenant's edits never touch the global base catalogue
 * or another tenant's data (LOC-03/04/12, AT-23, SRS §6.1 Configuration).
 */
final class TranslationEditor
{
    public function __construct(private readonly TenantContext $context) {}

    /** The current live (published) version for a tenant+locale, if any. */
    public function publishedVersion(Tenant $tenant, string $locale): ?TenantTranslationVersion
    {
        return $this->context->withTenant($tenant, fn () => TenantTranslationVersion::query()
            ->where('locale', $locale)
            ->where('state', 'published')
            ->latest('version')
            ->first());
    }

    /**
     * Start a new draft, seeded from the current published version's entries so
     * editing begins from what is live.
     */
    public function createDraft(Tenant $tenant, string $locale): TenantTranslationVersion
    {
        return $this->context->withTenant($tenant, function () use ($tenant, $locale) {
            return DB::transaction(function () use ($tenant, $locale) {
                // Reuse an existing open draft rather than stacking duplicates.
                $existing = TenantTranslationVersion::query()
                    ->where('locale', $locale)
                    ->where('state', 'draft')
                    ->latest('version')
                    ->first();

                if ($existing !== null) {
                    return $existing;
                }

                $next = (int) TenantTranslationVersion::query()
                    ->where('locale', $locale)
                    ->max('version') + 1;

                $draft = TenantTranslationVersion::create([
                    'locale' => $locale,
                    'version' => $next,
                    'state' => 'draft',
                    'author_id' => Auth::id(),
                ]);

                $published = TenantTranslationVersion::query()
                    ->where('locale', $locale)
                    ->where('state', 'published')
                    ->latest('version')
                    ->first();

                if ($published !== null) {
                    foreach ($published->entries as $entry) {
                        TenantTranslationEntry::create([
                            'tenant_translation_version_id' => $draft->id,
                            'locale' => $locale,
                            'key' => $entry->key,
                            'value' => $entry->value,
                        ]);
                    }
                }

                Audit::record(
                    action: 'translation.draft_created',
                    tenantId: $tenant->id,
                    resourceType: 'tenant_translation_version',
                    resourceId: (string) $draft->id,
                    changes: ['locale' => $locale, 'version' => $next],
                );

                return $draft;
            });
        });
    }

    /** Set/replace one override on a draft. Rejects unknown and protected keys. */
    public function putEntry(TenantTranslationVersion $draft, string $key, string $value): TenantTranslationEntry
    {
        if ($draft->state !== 'draft') {
            throw new TranslationEditorException('Only draft versions can be edited.');
        }

        $baseKey = BaseTranslationKey::query()->where('key', $key)->first();

        if ($baseKey === null) {
            throw new TranslationEditorException("Unknown translation key: {$key}");
        }

        if ($baseKey->is_protected) {
            // LOC-12: protected keys (identifiers, security, codes) cannot be overridden.
            throw new TranslationEditorException("Translation key \"{$key}\" is protected and cannot be overridden.");
        }

        if (mb_strlen($value) > 2000) {
            throw new TranslationEditorException('Translation value exceeds the maximum length.');
        }

        $tenant = Tenant::findOrFail($draft->tenant_id);

        return $this->context->withTenant($tenant, fn () => TenantTranslationEntry::updateOrCreate(
            ['tenant_translation_version_id' => $draft->id, 'key' => $key],
            ['locale' => $draft->locale, 'value' => $value],
        ));
    }

    /** Publish a draft: supersede the current published, make this one live. */
    public function publish(TenantTranslationVersion $draft): TenantTranslationVersion
    {
        if ($draft->state !== 'draft') {
            throw new TranslationEditorException('Only a draft can be published.');
        }

        $tenant = Tenant::findOrFail($draft->tenant_id);

        return $this->context->withTenant($tenant, function () use ($draft, $tenant) {
            return DB::transaction(function () use ($draft, $tenant) {
                TenantTranslationVersion::query()
                    ->where('locale', $draft->locale)
                    ->where('state', 'published')
                    ->update(['state' => 'superseded']);

                $draft->update(['state' => 'published', 'published_at' => now()]);

                Audit::record(
                    action: 'translation.published',
                    tenantId: $tenant->id,
                    resourceType: 'tenant_translation_version',
                    resourceId: (string) $draft->id,
                    changes: ['locale' => $draft->locale, 'version' => $draft->version],
                );

                return $draft->refresh();
            });
        });
    }

    /**
     * Roll back to an earlier version by creating a NEW published version that
     * copies the target's entries (history preserved; never destructive).
     */
    public function rollbackTo(Tenant $tenant, string $locale, int $targetVersionNumber): TenantTranslationVersion
    {
        return $this->context->withTenant($tenant, function () use ($tenant, $locale, $targetVersionNumber) {
            return DB::transaction(function () use ($tenant, $locale, $targetVersionNumber) {
                $target = TenantTranslationVersion::query()
                    ->where('locale', $locale)
                    ->where('version', $targetVersionNumber)
                    ->with('entries')
                    ->first();

                if ($target === null) {
                    throw new TranslationEditorException("No version {$targetVersionNumber} to roll back to.");
                }

                $next = (int) TenantTranslationVersion::query()
                    ->where('locale', $locale)
                    ->max('version') + 1;

                TenantTranslationVersion::query()
                    ->where('locale', $locale)
                    ->where('state', 'published')
                    ->update(['state' => 'superseded']);

                $new = TenantTranslationVersion::create([
                    'locale' => $locale,
                    'version' => $next,
                    'state' => 'published',
                    'author_id' => Auth::id(),
                    'published_at' => now(),
                ]);

                foreach ($target->entries as $entry) {
                    TenantTranslationEntry::create([
                        'tenant_translation_version_id' => $new->id,
                        'locale' => $locale,
                        'key' => $entry->key,
                        'value' => $entry->value,
                    ]);
                }

                Audit::record(
                    action: 'translation.rolled_back',
                    tenantId: $tenant->id,
                    resourceType: 'tenant_translation_version',
                    resourceId: (string) $new->id,
                    changes: ['locale' => $locale, 'restored_from' => $targetVersionNumber, 'new_version' => $next],
                );

                return $new;
            });
        });
    }
}
