<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Web\Models\CmsPage;
use App\Domain\Web\Services\CmsService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Public-site content console (WEB CMS). Authors localized content blocks that
 * render on the public portal; only published blocks are shown publicly. Gated
 * on the 'web.cms.manage' permission; every query is tenant-scoped.
 */
class CmsController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly CmsService $cms,
    ) {}

    public function index(): View
    {
        $this->gate();
        $tenant = $this->context->tenant();

        return view('tenant.cms', [
            'tenant' => $tenant,
            'pages' => CmsPage::query()->orderBy('slug')->orderBy('locale')->get(),
            'locales' => $tenant->enabled_locales ?? [$tenant->default_locale],
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $this->gate();
        $data = $request->validate([
            'slug' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9\-]+$/'],
            'locale' => ['required', 'string', 'max:12'],
            'title' => ['nullable', 'string', 'max:160'],
            'body' => ['nullable', 'string', 'max:5000'],
        ]);

        $this->cms->save($data['slug'], $data['locale'], $data['title'] ?? null, $data['body'] ?? null);

        return back()->with('status', 'Content saved as draft.');
    }

    public function publish(Request $request, CmsPage $cmsPage): RedirectResponse
    {
        $this->gate();
        $this->cms->publish($cmsPage);

        return back()->with('status', "Published {$cmsPage->slug} ({$cmsPage->locale}).");
    }

    public function unpublish(Request $request, CmsPage $cmsPage): RedirectResponse
    {
        $this->gate();
        $this->cms->unpublish($cmsPage);

        return back()->with('status', "Unpublished {$cmsPage->slug} ({$cmsPage->locale}).");
    }

    private function gate(): void
    {
        abort_unless($this->access->tenantAllows(Auth::user(), $this->context->tenant(), 'web.cms.manage'), 403);
    }
}
