<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Domain\Access\AccessManager;
use App\Domain\Platform\MasterDataService;
use App\Domain\Platform\Models\MasterDataItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Platform master-data console (brief §27, §34 Administration → Master Data).
 * Platform staff manage the global reference catalogues. Gated on
 * platform.masterdata.manage.
 */
class PlatformMasterDataController
{
    public function __construct(
        private readonly AccessManager $access,
        private readonly MasterDataService $service,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize();

        $catalog = $request->query('catalog', array_key_first(MasterDataService::CATALOGS));
        if (! array_key_exists($catalog, MasterDataService::CATALOGS)) {
            $catalog = array_key_first(MasterDataService::CATALOGS);
        }

        return view('platform.masterdata.index', [
            'catalogs' => MasterDataService::CATALOGS,
            'counts' => $this->service->counts(),
            'active' => $catalog,
            'items' => $this->service->items($catalog),
        ]);
    }

    public function store(Request $request, string $catalog): RedirectResponse
    {
        $this->authorize();
        $this->guard($catalog);

        $data = $request->validate([
            'label' => ['required', 'string', 'max:120'],
            'label_am' => ['nullable', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:60'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $this->service->create($catalog, $data);

        return redirect()->route('platform.masterdata', ['catalog' => $catalog])->with('status', 'Item added.');
    }

    public function update(Request $request, int $item): RedirectResponse
    {
        $this->authorize();
        $model = MasterDataItem::findOrFail($item);

        $data = $request->validate([
            'label' => ['required', 'string', 'max:120'],
            'label_am' => ['nullable', 'string', 'max:120'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $this->service->update($model, $data + ['is_active' => $request->boolean('is_active')]);

        return redirect()->route('platform.masterdata', ['catalog' => $model->catalog])->with('status', 'Item updated.');
    }

    public function destroy(int $item): RedirectResponse
    {
        $this->authorize();
        $model = MasterDataItem::findOrFail($item);
        $catalog = $model->catalog;
        $this->service->delete($model);

        return redirect()->route('platform.masterdata', ['catalog' => $catalog])->with('status', 'Item removed.');
    }

    private function guard(string $catalog): void
    {
        abort_unless(array_key_exists($catalog, MasterDataService::CATALOGS), 404);
    }

    private function authorize(): void
    {
        abort_unless($this->access->platformAllows(Auth::user(), 'platform.masterdata.manage'), 403);
    }
}
