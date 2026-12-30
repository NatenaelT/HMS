<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Domain\Access\AccessManager;
use App\Domain\Platform\Models\PlatformCmsPage;
use App\Domain\Platform\PlatformCmsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Platform marketing CMS console (brief §15, §34 Platform CMS). Content for the
 * commercial website with draft/publish/unpublish/rollback. Gated on
 * platform.cms.manage. Pricing is rendered from published plan records, not here.
 */
class PlatformCmsController
{
    public function __construct(
        private readonly AccessManager $access,
        private readonly PlatformCmsService $cms,
    ) {}

    public function index(): View
    {
        $this->authorize();

        return view('platform.cms.index', [
            'pages' => $this->cms->pages(),
            'pageTypes' => PlatformCmsService::PAGES,
            'locales' => ['en' => 'English', 'am' => 'አማርኛ'],
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $this->authorize();

        $data = $request->validate([
            'slug' => ['required', 'string', 'max:80'],
            'locale' => ['required', 'in:en,am'],
            'title' => ['required', 'string', 'max:160'],
            'body' => ['nullable', 'string'],
            'meta_description' => ['nullable', 'string', 'max:300'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $this->cms->save($data['slug'], $data['locale'], $data);

        return redirect()->route('platform.cms')->with('status', 'Content saved as a draft.');
    }

    public function publish(int $page): RedirectResponse
    {
        $this->authorize();
        $this->cms->publish($this->find($page));

        return redirect()->route('platform.cms')->with('status', 'Page published.');
    }

    public function unpublish(int $page): RedirectResponse
    {
        $this->authorize();
        $this->cms->unpublish($this->find($page));

        return redirect()->route('platform.cms')->with('status', 'Page unpublished.');
    }

    public function rollback(int $page): RedirectResponse
    {
        $this->authorize();
        $this->cms->rollback($this->find($page));

        return redirect()->route('platform.cms')->with('status', 'Reverted to the published version.');
    }

    private function find(int $id): PlatformCmsPage
    {
        return PlatformCmsPage::findOrFail($id);
    }

    private function authorize(): void
    {
        abort_unless($this->access->platformAllows(Auth::user(), 'platform.cms.manage'), 403);
    }
}
