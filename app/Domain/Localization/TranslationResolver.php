<?php

declare(strict_types=1);

namespace App\Domain\Localization;

use App\Domain\Localization\Models\BaseTranslationValue;
use App\Domain\Localization\Models\TenantTranslationVersion;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;

/**
 * Deterministic text resolution (LOC-05):
 *   published tenant override (tenant+locale)
 *   -> base value for that locale
 *   -> documented English base fallback
 *   -> missing-key marker (flagged for review).
 *
 * Never borrows another tenant's translation. Cached by tenant+locale+published
 * version id so publishing (a new version id) invalidates automatically (§8.9).
 */
final class TranslationResolver
{
    private const FALLBACK_LOCALE = 'en';

    public function __construct(private readonly TenantContext $context) {}

    public function get(Tenant $tenant, string $locale, string $key): string
    {
        $map = $this->map($tenant, $locale);

        return $map[$key] ?? $this->missingMarker($key);
    }

    public function isMissing(Tenant $tenant, string $locale, string $key): bool
    {
        return ! array_key_exists($key, $this->map($tenant, $locale));
    }

    /**
     * Full resolved catalogue for a tenant+locale.
     *
     * @return array<string, string>
     */
    public function map(Tenant $tenant, string $locale): array
    {
        return $this->context->withTenant($tenant, function () use ($tenant, $locale) {
            $publishedId = (int) ($this->publishedVersionId($locale) ?? 0);

            return Cache::rememberForever(
                "betanor:tr:{$tenant->id}:{$locale}:{$publishedId}",
                fn () => $this->buildMap($locale, $publishedId),
            );
        });
    }

    /** @return array<string, string> */
    private function buildMap(string $locale, int $publishedVersionId): array
    {
        // Base English fallback first, then base locale, then tenant overrides.
        $map = $this->baseValues(self::FALLBACK_LOCALE);

        if ($locale !== self::FALLBACK_LOCALE) {
            $map = array_merge($map, $this->baseValues($locale));
        }

        if ($publishedVersionId > 0) {
            // Tenant-scoped (runs inside withTenant): only this tenant's entries.
            $version = TenantTranslationVersion::query()
                ->where('id', $publishedVersionId)
                ->with('entries')
                ->first();

            if ($version !== null) {
                foreach ($version->entries as $entry) {
                    $map[$entry->key] = $entry->value;
                }
            }
        }

        return $map;
    }

    /** @return array<string, string> */
    private function baseValues(string $locale): array
    {
        return BaseTranslationValue::query()
            ->where('locale', $locale)
            ->with('key:id,key')
            ->get()
            ->mapWithKeys(fn (BaseTranslationValue $v) => [$v->key->key => $v->value])
            ->all();
    }

    private function publishedVersionId(string $locale): ?int
    {
        // Tenant-scoped (runs inside withTenant).
        return TenantTranslationVersion::query()
            ->where('locale', $locale)
            ->where('state', 'published')
            ->latest('version')
            ->value('id');
    }

    private function missingMarker(string $key): string
    {
        return "⟦{$key}⟧";
    }
}
