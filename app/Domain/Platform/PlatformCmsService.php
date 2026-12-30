<?php

declare(strict_types=1);

namespace App\Domain\Platform;

use App\Domain\Access\Audit;
use App\Domain\Platform\Models\PlatformCmsPage;
use Illuminate\Support\Collection;

/**
 * Platform marketing CMS authoring (brief §15). Draft/publish/unpublish with a
 * published snapshot so an edit can be rolled back to the last published state.
 * All changes are audited. Content is platform-global.
 */
class PlatformCmsService
{
    /** The marketing pages the commercial site expects. */
    public const PAGES = [
        'home' => 'Homepage',
        'features' => 'Features',
        'pricing' => 'Pricing',
        'about' => 'About us',
        'contact' => 'Contact',
        'demo' => 'Request a demo',
        'help' => 'Help center',
        'faq' => 'FAQs',
        'terms' => 'Terms & conditions',
        'privacy' => 'Privacy policy',
    ];

    /** @return Collection<int, PlatformCmsPage> */
    public function pages(): Collection
    {
        return PlatformCmsPage::query()->orderBy('sort_order')->orderBy('slug')->orderBy('locale')->get();
    }

    public function save(string $slug, string $locale, array $data): PlatformCmsPage
    {
        $page = PlatformCmsPage::firstOrNew(['slug' => $slug, 'locale' => $locale]);
        $page->title = $data['title'] ?? $page->title ?? ucfirst($slug);
        $page->body = $data['body'] ?? null;
        $page->meta_description = $data['meta_description'] ?? null;
        $page->sort_order = (int) ($data['sort_order'] ?? $page->sort_order ?? 0);
        if (! $page->exists) {
            $page->status = PlatformCmsPage::STATUS_DRAFT;
        }
        $page->save();

        Audit::record('platform.cms.saved', null, 'cms_page', (string) $page->id, null, ['slug' => $slug, 'locale' => $locale]);

        return $page;
    }

    public function publish(PlatformCmsPage $page): PlatformCmsPage
    {
        $page->update([
            'status' => PlatformCmsPage::STATUS_PUBLISHED,
            'published_body' => $page->body,
            'published_at' => now(),
        ]);
        Audit::record('platform.cms.published', null, 'cms_page', (string) $page->id, null, ['slug' => $page->slug, 'locale' => $page->locale]);

        return $page;
    }

    public function unpublish(PlatformCmsPage $page): PlatformCmsPage
    {
        $page->update(['status' => PlatformCmsPage::STATUS_DRAFT, 'published_at' => null]);
        Audit::record('platform.cms.unpublished', null, 'cms_page', (string) $page->id);

        return $page;
    }

    /** Revert the working copy to the last published snapshot (rollback). */
    public function rollback(PlatformCmsPage $page): PlatformCmsPage
    {
        if ($page->published_body !== null) {
            $page->update(['body' => $page->published_body]);
            Audit::record('platform.cms.rolledback', null, 'cms_page', (string) $page->id);
        }

        return $page;
    }

    public function resolvePublished(string $slug, string $locale): ?PlatformCmsPage
    {
        return PlatformCmsPage::query()
            ->where('slug', $slug)
            ->where('locale', $locale)
            ->where('status', PlatformCmsPage::STATUS_PUBLISHED)
            ->first();
    }
}
