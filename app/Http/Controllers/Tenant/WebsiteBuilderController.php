<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Web\Models\TenantWebsitePage;
use App\Domain\Web\Services\WebsiteBuilderService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Tenant website builder console (brief §23). Section-based page building with
 * draft/publish/rollback/duplicate/archive. Gated on web.cms.manage and scoped
 * to the acting tenant; cross-tenant page ids 404.
 */
class WebsiteBuilderController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly WebsiteBuilderService $builder,
    ) {}

    public function index(): View
    {
        $tenant = $this->authorize();

        return view('tenant.website.index', [
            'tenant' => $tenant,
            'pages' => $this->builder->pages($tenant),
            'pageTypes' => WebsiteBuilderService::PAGE_TYPES,
        ]);
    }

    public function show(int $page): View
    {
        $tenant = $this->authorize();
        $model = $this->find($tenant->id, $page);

        return view('tenant.website.edit', [
            'tenant' => $tenant,
            'page' => $model,
            'sections' => $this->builder->sectionsWithAvailability($tenant, $model->sections),
            'sectionTypes' => WebsiteBuilderService::SECTION_TYPES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = $this->authorize();
        $data = $request->validate([
            'page_type' => ['required', 'string'],
            'title' => ['required', 'string', 'max:160'],
            'locale' => ['required', 'in:en,am'],
        ]);

        $page = $this->builder->create($tenant, $data['page_type'], $data['title'], $data['locale']);

        return redirect()->route('website.show', $page->id)->with('status', 'Page created. Add some sections.');
    }

    public function addSection(Request $request, int $page): RedirectResponse
    {
        $tenant = $this->authorize();
        $data = $request->validate([
            'type' => ['required', 'string'],
            'heading' => ['nullable', 'string', 'max:160'],
            'body' => ['nullable', 'string', 'max:4000'],
        ]);

        $this->builder->addSection($tenant, $this->find($tenant->id, $page), $data['type'], $data);

        return back()->with('status', 'Section added.');
    }

    public function moveSection(Request $request, int $page): RedirectResponse
    {
        $tenant = $this->authorize();
        $data = $request->validate([
            'index' => ['required', 'integer', 'min:0'],
            'direction' => ['required', 'in:up,down'],
        ]);

        $this->builder->moveSection($tenant, $this->find($tenant->id, $page), $data['index'], $data['direction']);

        return back();
    }

    public function removeSection(Request $request, int $page): RedirectResponse
    {
        $tenant = $this->authorize();
        $data = $request->validate(['index' => ['required', 'integer', 'min:0']]);

        $this->builder->removeSection($tenant, $this->find($tenant->id, $page), $data['index']);

        return back()->with('status', 'Section removed.');
    }

    public function publish(int $page): RedirectResponse
    {
        $tenant = $this->authorize();
        $this->builder->publish($tenant, $this->find($tenant->id, $page));

        return back()->with('status', 'Page published.');
    }

    public function unpublish(int $page): RedirectResponse
    {
        $tenant = $this->authorize();
        $this->builder->unpublish($tenant, $this->find($tenant->id, $page));

        return back()->with('status', 'Page unpublished.');
    }

    public function rollback(int $page): RedirectResponse
    {
        $tenant = $this->authorize();
        $this->builder->rollback($tenant, $this->find($tenant->id, $page));

        return back()->with('status', 'Reverted to the published version.');
    }

    public function duplicate(int $page): RedirectResponse
    {
        $tenant = $this->authorize();
        $copy = $this->builder->duplicate($tenant, $this->find($tenant->id, $page));

        return redirect()->route('website.show', $copy->id)->with('status', 'Page duplicated.');
    }

    public function archive(int $page): RedirectResponse
    {
        $tenant = $this->authorize();
        $this->builder->archive($tenant, $this->find($tenant->id, $page));

        return redirect()->route('website.index')->with('status', 'Page archived.');
    }

    private function find(int $tenantId, int $id): TenantWebsitePage
    {
        return TenantWebsitePage::query()->where('tenant_id', $tenantId)->findOrFail($id);
    }

    private function authorize()
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, 'web.cms.manage'), 403);

        return $tenant;
    }
}
