<?php

declare(strict_types=1);

namespace App\Domain\Platform;

use App\Domain\Access\Audit;
use App\Domain\Platform\Models\MasterDataItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Platform master-data administration (brief §27). Manages the platform-global
 * reference catalogues used across the product. Separate from tenant-managed
 * catalogues (e.g. departments). Every change is audited.
 */
class MasterDataService
{
    /** The platform reference catalogues and their human labels. */
    public const CATALOGS = [
        'business_category' => 'Business categories',
        'property_type' => 'Property types',
        'job_position' => 'Job positions',
        'employment_type' => 'Employment types',
        'currency' => 'Currencies',
        'language' => 'Languages',
        'timezone' => 'Timezones',
        'payment_method_type' => 'Payment method types',
        'tax_category' => 'Tax categories',
        'document_type' => 'Document types',
        'device_category' => 'Device categories',
        'notification_type' => 'Notification types',
        'service_category' => 'Service categories',
        'administrative_status' => 'Administrative statuses',
    ];

    /** @return Collection<int, MasterDataItem> */
    public function items(string $catalog): Collection
    {
        $this->assertCatalog($catalog);

        return MasterDataItem::query()
            ->where('catalog', $catalog)
            ->orderBy('sort_order')
            ->orderBy('label')
            ->get();
    }

    /** @return array<string, int> catalog key => item count */
    public function counts(): array
    {
        return MasterDataItem::query()
            ->selectRaw('catalog, count(*) as c')
            ->groupBy('catalog')
            ->pluck('c', 'catalog')
            ->all();
    }

    public function create(string $catalog, array $data): MasterDataItem
    {
        $this->assertCatalog($catalog);

        $code = Str::slug($data['code'] ?? $data['label'] ?? '', '_');
        if ($code === '') {
            throw new InvalidArgumentException('A code or label is required.');
        }

        $item = MasterDataItem::create([
            'catalog' => $catalog,
            'code' => $this->uniqueCode($catalog, $code),
            'label' => trim($data['label'] ?? $code),
            'label_am' => $data['label_am'] ?? null,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        Audit::record('platform.masterdata.created', null, 'master_data', (string) $item->id, null, ['catalog' => $catalog, 'code' => $item->code]);

        return $item;
    }

    public function update(MasterDataItem $item, array $data): MasterDataItem
    {
        $item->update([
            'label' => trim($data['label'] ?? $item->label),
            'label_am' => $data['label_am'] ?? null,
            'sort_order' => (int) ($data['sort_order'] ?? $item->sort_order),
            'is_active' => (bool) ($data['is_active'] ?? false),
        ]);

        Audit::record('platform.masterdata.updated', null, 'master_data', (string) $item->id, null, ['catalog' => $item->catalog]);

        return $item;
    }

    public function delete(MasterDataItem $item): void
    {
        $id = $item->id;
        $catalog = $item->catalog;
        $item->delete();
        Audit::record('platform.masterdata.deleted', null, 'master_data', (string) $id, null, ['catalog' => $catalog]);
    }

    private function assertCatalog(string $catalog): void
    {
        if (! isset(self::CATALOGS[$catalog])) {
            throw new InvalidArgumentException("Unknown catalog: {$catalog}");
        }
    }

    private function uniqueCode(string $catalog, string $base): string
    {
        $code = $base;
        $n = 1;
        while (MasterDataItem::query()->where('catalog', $catalog)->where('code', $code)->exists()) {
            $code = $base.'_'.(++$n);
        }

        return $code;
    }
}
