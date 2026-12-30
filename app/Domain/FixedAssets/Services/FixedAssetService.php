<?php

declare(strict_types=1);

namespace App\Domain\FixedAssets\Services;

use App\Domain\Access\Audit;
use App\Domain\FixedAssets\Exceptions\FixedAssetException;
use App\Domain\FixedAssets\Models\FixedAsset;
use Illuminate\Support\Carbon;

/**
 * Fixed-asset domain service. Runs inside the active tenant context; every
 * mutation is audited. Depreciation is straight-line and derived on read from
 * cost, salvage and useful life, so no separate schedule can drift.
 */
class FixedAssetService
{
    /** @param array<string, mixed> $data */
    public function register(array $data): FixedAsset
    {
        $cost = (int) ($data['cost_minor'] ?? 0);
        $salvage = (int) ($data['salvage_minor'] ?? 0);
        $life = (int) ($data['useful_life_months'] ?? 0);

        if ($cost <= 0) {
            throw new FixedAssetException('Asset cost must be positive.');
        }
        if ($salvage < 0 || $salvage > $cost) {
            throw new FixedAssetException('Salvage value must be between 0 and cost.');
        }
        if ($life <= 0) {
            throw new FixedAssetException('Useful life must be at least one month.');
        }

        $asset = FixedAsset::create([
            'name' => $data['name'],
            'category' => $data['category'] ?? 'equipment',
            'asset_tag' => $data['asset_tag'] ?? null,
            'acquired_on' => Carbon::parse($data['acquired_on'])->toDateString(),
            'cost_minor' => $cost,
            'salvage_minor' => $salvage,
            'useful_life_months' => $life,
            'notes' => $data['notes'] ?? null,
        ]);

        Audit::record('fixed_asset.registered', $asset->tenant_id, 'fixed_asset', (string) $asset->id, null, [
            'name' => $asset->name, 'cost_minor' => $cost,
        ]);

        return $asset;
    }

    /**
     * Dispose of an asset and return the realised gain/loss against net book
     * value (positive = gain, negative = loss).
     */
    public function dispose(FixedAsset $asset, string $disposedOn, int $proceedsMinor): int
    {
        if ($asset->status === 'disposed') {
            throw new FixedAssetException('Asset is already disposed.');
        }
        if ($proceedsMinor < 0) {
            throw new FixedAssetException('Disposal proceeds cannot be negative.');
        }

        $date = Carbon::parse($disposedOn);
        if ($date->lessThan($asset->acquired_on)) {
            throw new FixedAssetException('Disposal date precedes acquisition.');
        }

        $nbv = $asset->netBookValueMinor($date);
        $gainLoss = $proceedsMinor - $nbv;

        $asset->update([
            'status' => 'disposed',
            'disposed_on' => $date->toDateString(),
            'disposal_proceeds_minor' => $proceedsMinor,
        ]);

        Audit::record('fixed_asset.disposed', $asset->tenant_id, 'fixed_asset', (string) $asset->id, null, [
            'proceeds_minor' => $proceedsMinor, 'net_book_value_minor' => $nbv, 'gain_loss_minor' => $gainLoss,
        ]);

        return $gainLoss;
    }

    /** @return array{cost_minor: int, accumulated_minor: int, net_book_value_minor: int} */
    public function registerTotals(?Carbon $asOf = null): array
    {
        $asOf ??= now();
        $cost = 0;
        $accum = 0;
        $nbv = 0;

        foreach (FixedAsset::query()->where('status', 'active')->get() as $asset) {
            $cost += $asset->cost_minor;
            $accum += $asset->accumulatedDepreciationMinor($asOf);
            $nbv += $asset->netBookValueMinor($asOf);
        }

        return ['cost_minor' => $cost, 'accumulated_minor' => $accum, 'net_book_value_minor' => $nbv];
    }
}
