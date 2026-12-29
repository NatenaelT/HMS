<?php

declare(strict_types=1);

namespace App\Domain\Web\Services;

use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Web\Models\CmsPage;
use App\Support\Tenancy\TenantContext;

/**
 * Editable public-site content (WEB CMS). Authoring upserts a draft/published
 * block per (slug, locale); public rendering resolves the published block for
 * the requested locale, falling back to the tenant's default locale. Drafts are
 * never returned to the public resolver.
 */
class CmsService
{
    public function __construct(private readonly TenantContext $context) {}

    public function save(string $slug, string $locale, ?string $title, ?string $body): CmsPage
    {
        $page = CmsPage::firstOrNew([
            'tenant_id' => $this->context->id(),
            'slug' => $slug,
            'locale' => $locale,
        ]);
        $page->title = $title;
        $page->body = $body;
        $page->save();

        return $page;
    }

    public function publish(CmsPage $page): CmsPage
    {
        $page->update(['status' => CmsPage::STATUS_PUBLISHED, 'published_at' => now()]);

        return $page->refresh();
    }

    public function unpublish(CmsPage $page): CmsPage
    {
        $page->update(['status' => CmsPage::STATUS_DRAFT, 'published_at' => null]);

        return $page->refresh();
    }

    /**
     * Resolve the published block for a slug, preferring $locale then the
     * tenant's default locale. Returns null when nothing is published.
     */
    public function resolvePublished(Tenant $tenant, string $slug, string $locale): ?CmsPage
    {
        $query = CmsPage::query()
            ->where('slug', $slug)
            ->where('status', CmsPage::STATUS_PUBLISHED);

        $preferred = (clone $query)->where('locale', $locale)->first();
        if ($preferred !== null) {
            return $preferred;
        }

        return (clone $query)->where('locale', $tenant->default_locale)->first();
    }
}
