<?php

declare(strict_types=1);

namespace App\Http\Controllers\Commercial;

use App\Domain\Commercial\CommercialCatalog;
use App\Domain\Platform\PlatformCmsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Public commercial website for hospitality.betanor.et (spec §3, §4).
 *
 * Independent of the platform administration console. Marketing copy is served
 * from the platform CMS; pricing and package comparison are built live from
 * PUBLISHED plan records — nothing is hardcoded. All pages are mobile-first
 * (shared responsive layout) and localized (English / Amharic).
 */
final class CommercialController
{
    public function __construct(
        private readonly CommercialCatalog $catalog,
        private readonly PlatformCmsService $cms,
    ) {}

    /** Homepage — hero + CMS intro + featured packages. */
    public function home(Request $request): View
    {
        $locale = $this->locale($request);
        $packages = $this->catalog->packages();

        return view('commercial.home', [
            'locale' => $locale,
            'page' => $this->cms->resolvePublished('home', $locale),
            'packages' => $packages,
            'industries' => CommercialCatalog::INDUSTRIES,
        ]);
    }

    /** Dynamic pricing + package comparison (spec §4). */
    public function pricing(Request $request): View
    {
        $locale = $this->locale($request);
        $packages = $this->catalog->packages();

        return view('commercial.pricing', [
            'locale' => $locale,
            'page' => $this->cms->resolvePublished('pricing', $locale),
            'packages' => $packages,
            'comparison' => $this->catalog->comparison($packages),
            'addons' => $this->catalog->addons(),
        ]);
    }

    /** A CMS-managed marketing page (features, about, contact, faq, terms, privacy …). */
    public function page(Request $request, string $slug): View
    {
        abort_unless(array_key_exists($slug, PlatformCmsService::PAGES), 404);

        $locale = $this->locale($request);
        $page = $this->cms->resolvePublished($slug, $locale)
            ?? ($locale !== 'en' ? $this->cms->resolvePublished($slug, 'en') : null);

        abort_if($page === null, 404);

        return view('commercial.page', [
            'locale' => $locale,
            'slug' => $slug,
            'title' => PlatformCmsService::PAGES[$slug],
            'page' => $page,
        ]);
    }

    /** Industry landing page for one hospitality business type (spec §3). */
    public function industry(Request $request, string $slug): View
    {
        abort_unless(array_key_exists($slug, CommercialCatalog::INDUSTRIES), 404);

        $locale = $this->locale($request);

        return view('commercial.industry', [
            'locale' => $locale,
            'slug' => $slug,
            'industry' => CommercialCatalog::INDUSTRIES[$slug],
            'packages' => $this->catalog->packagesForIndustry($slug),
            'industries' => CommercialCatalog::INDUSTRIES,
        ]);
    }

    /** Resolve a safe display locale from ?lang / session, constrained to supported. */
    private function locale(Request $request): string
    {
        $supported = (array) config('betanor.supported_locales', ['en']);
        $choice = (string) $request->query('lang', (string) session('commercial_locale', ''));

        if (in_array($choice, $supported, true)) {
            session(['commercial_locale' => $choice]);
            app()->setLocale($choice);

            return $choice;
        }

        $default = (string) config('betanor.default_locale', 'en');
        app()->setLocale($default);

        return $default;
    }
}
