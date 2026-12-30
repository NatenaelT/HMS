<?php

declare(strict_types=1);

namespace App\Domain\Web\Services;

use App\Domain\Access\Audit;
use App\Domain\Commercial\QuotaService;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Web\Models\TenantWebsitePage;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Tenant website builder (brief §23). A section-based page builder: reusable
 * typed components in an ordered list, with draft/publish/rollback/duplicate/
 * archive. Booking, food-ordering and delivery sections only go live when the
 * tenant is entitled to the backing operational service; otherwise they are kept
 * but marked unavailable and never rendered as a working (but dead) page.
 */
class WebsiteBuilderService
{
    public const PAGE_TYPES = [
        'home' => 'Homepage', 'about' => 'About us', 'rooms' => 'Rooms & accommodation',
        'menus' => 'Restaurant menus', 'facilities' => 'Facilities', 'services' => 'Services',
        'events' => 'Events', 'gallery' => 'Gallery', 'promotions' => 'Promotions',
        'contact' => 'Contact', 'faqs' => 'FAQs', 'booking' => 'Booking',
        'food_ordering' => 'Food ordering', 'delivery' => 'Delivery tracking', 'policies' => 'Policies',
    ];

    public const SECTION_TYPES = [
        'banner' => 'Image banner', 'text' => 'Text section', 'gallery' => 'Gallery',
        'room_listing' => 'Room listing', 'menu_listing' => 'Menu listing',
        'service_cards' => 'Service cards', 'contact_form' => 'Contact form', 'cta' => 'Call to action',
        'booking' => 'Booking widget', 'food_order' => 'Food ordering widget', 'delivery_tracking' => 'Delivery tracking widget',
    ];

    /** Section type => feature key it requires to be entitled & functional. */
    public const GATED_SECTIONS = [
        'booking' => 'pms',
        'food_order' => 'pos',
        'delivery_tracking' => 'pos',
    ];

    public function __construct(
        private readonly TenantContext $context,
        private readonly QuotaService $quota,
    ) {}

    /** @return Collection<int, TenantWebsitePage> */
    public function pages(Tenant $tenant): Collection
    {
        return $this->context->withTenant($tenant, fn () => TenantWebsitePage::query()
            ->whereNull('archived_at')->orderBy('sort_order')->orderBy('slug')->get());
    }

    public function create(Tenant $tenant, string $pageType, string $title, string $locale = 'en'): TenantWebsitePage
    {
        if (! isset(self::PAGE_TYPES[$pageType])) {
            throw new InvalidArgumentException("Unknown page type: {$pageType}");
        }

        return $this->context->withTenant($tenant, function () use ($tenant, $pageType, $title, $locale) {
            $slug = $this->uniqueSlug($tenant, Str::slug($title ?: $pageType) ?: $pageType, $locale);
            $page = TenantWebsitePage::create([
                'slug' => $slug, 'locale' => $locale, 'page_type' => $pageType,
                'title' => $title ?: self::PAGE_TYPES[$pageType], 'sections' => [],
            ]);
            Audit::record('web.page.created', $tenant->id, 'website_page', (string) $page->id, null, ['slug' => $slug]);

            return $page;
        });
    }

    public function addSection(Tenant $tenant, TenantWebsitePage $page, string $type, array $content): TenantWebsitePage
    {
        if (! isset(self::SECTION_TYPES[$type])) {
            throw new InvalidArgumentException("Unknown section type: {$type}");
        }

        return $this->mutate($tenant, $page, function (array $sections) use ($type, $content) {
            $sections[] = [
                'type' => $type,
                'heading' => $content['heading'] ?? null,
                'body' => $content['body'] ?? null,
            ];

            return $sections;
        });
    }

    public function removeSection(Tenant $tenant, TenantWebsitePage $page, int $index): TenantWebsitePage
    {
        return $this->mutate($tenant, $page, function (array $sections) use ($index) {
            if (isset($sections[$index])) {
                array_splice($sections, $index, 1);
            }

            return $sections;
        });
    }

    public function moveSection(Tenant $tenant, TenantWebsitePage $page, int $index, string $direction): TenantWebsitePage
    {
        return $this->mutate($tenant, $page, function (array $sections) use ($index, $direction) {
            $target = $direction === 'up' ? $index - 1 : $index + 1;
            if (isset($sections[$index], $sections[$target])) {
                [$sections[$index], $sections[$target]] = [$sections[$target], $sections[$index]];
            }

            return $sections;
        });
    }

    public function publish(Tenant $tenant, TenantWebsitePage $page): TenantWebsitePage
    {
        return $this->context->withTenant($tenant, function () use ($tenant, $page) {
            $page->update([
                'status' => TenantWebsitePage::STATUS_PUBLISHED,
                'published_sections' => $page->sections,
                'published_at' => now(),
            ]);
            Audit::record('web.page.published', $tenant->id, 'website_page', (string) $page->id);

            return $page;
        });
    }

    public function unpublish(Tenant $tenant, TenantWebsitePage $page): TenantWebsitePage
    {
        return $this->context->withTenant($tenant, function () use ($tenant, $page) {
            $page->update(['status' => TenantWebsitePage::STATUS_DRAFT, 'published_at' => null]);
            Audit::record('web.page.unpublished', $tenant->id, 'website_page', (string) $page->id);

            return $page;
        });
    }

    public function rollback(Tenant $tenant, TenantWebsitePage $page): TenantWebsitePage
    {
        return $this->context->withTenant($tenant, function () use ($tenant, $page) {
            $page->update(['sections' => $page->published_sections ?? []]);
            Audit::record('web.page.rolledback', $tenant->id, 'website_page', (string) $page->id);

            return $page;
        });
    }

    public function duplicate(Tenant $tenant, TenantWebsitePage $page): TenantWebsitePage
    {
        return $this->context->withTenant($tenant, function () use ($tenant, $page) {
            $copy = TenantWebsitePage::create([
                'slug' => $this->uniqueSlug($tenant, $page->slug.'-copy', $page->locale),
                'locale' => $page->locale, 'page_type' => $page->page_type,
                'title' => $page->title.' (copy)', 'sections' => $page->sections ?? [],
            ]);
            Audit::record('web.page.duplicated', $tenant->id, 'website_page', (string) $copy->id, null, ['from' => $page->id]);

            return $copy;
        });
    }

    public function archive(Tenant $tenant, TenantWebsitePage $page): void
    {
        $this->context->withTenant($tenant, function () use ($tenant, $page) {
            $page->update(['archived_at' => now(), 'status' => TenantWebsitePage::STATUS_DRAFT]);
            Audit::record('web.page.archived', $tenant->id, 'website_page', (string) $page->id);
        });
    }

    public function restore(Tenant $tenant, TenantWebsitePage $page): void
    {
        $this->context->withTenant($tenant, function () use ($tenant, $page) {
            $page->update(['archived_at' => null]);
            Audit::record('web.page.restored', $tenant->id, 'website_page', (string) $page->id);
        });
    }

    /**
     * Annotate a page's sections with availability. A gated section is available
     * only when the tenant is entitled to its backing feature (brief §23).
     *
     * @return array<int, array<string,mixed>>
     */
    public function sectionsWithAvailability(Tenant $tenant, ?array $sections): array
    {
        $rows = [];
        foreach ($sections ?? [] as $i => $section) {
            $type = $section['type'] ?? 'text';
            $feature = self::GATED_SECTIONS[$type] ?? null;
            $available = $feature === null || $this->quota->isFeatureEnabled($tenant, $feature);
            $rows[] = $section + ['index' => $i, 'available' => $available, 'requires' => $feature];
        }

        return $rows;
    }

    private function mutate(Tenant $tenant, TenantWebsitePage $page, callable $fn): TenantWebsitePage
    {
        return $this->context->withTenant($tenant, function () use ($page, $fn) {
            $page->update(['sections' => array_values($fn($page->sections ?? []))]);

            return $page;
        });
    }

    private function uniqueSlug(Tenant $tenant, string $base, string $locale): string
    {
        $base = $base ?: 'page';
        $slug = $base;
        $n = 1;
        while (TenantWebsitePage::query()->where('slug', $slug)->where('locale', $locale)->exists()) {
            $slug = $base.'-'.(++$n);
        }

        return $slug;
    }
}
