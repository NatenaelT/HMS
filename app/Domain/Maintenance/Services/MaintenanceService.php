<?php

declare(strict_types=1);

namespace App\Domain\Maintenance\Services;

use App\Domain\Access\Audit;
use App\Domain\Hr\Models\Employee;
use App\Domain\Maintenance\Exceptions\MaintenanceException;
use App\Domain\Maintenance\Models\MaintenanceAsset;
use App\Domain\Maintenance\Models\WorkOrder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Engineering & maintenance domain service. All operations run inside the active
 * tenant context (the models are tenant-scoped); the service never accepts a
 * browser-supplied tenant id. Every mutation is audited.
 */
class MaintenanceService
{
    /**
     * Register a maintainable asset.
     *
     * @param  array<string, mixed>  $data
     */
    public function registerAsset(array $data): MaintenanceAsset
    {
        $asset = MaintenanceAsset::create([
            'name' => $data['name'],
            'code' => $data['code'] ?? null,
            'category' => $data['category'] ?? 'equipment',
            'location' => $data['location'] ?? null,
            'status' => $data['status'] ?? 'operational',
            'service_interval_days' => $data['service_interval_days'] ?? null,
            'last_serviced_on' => $data['last_serviced_on'] ?? null,
            'next_service_on' => $this->computeNextService($data),
            'notes' => $data['notes'] ?? null,
        ]);

        Audit::record('maintenance.asset.registered', $asset->tenant_id, 'maintenance_asset', (string) $asset->id, null, [
            'name' => $asset->name,
        ]);

        return $asset;
    }

    /**
     * Raise a work order. A `source_key` makes creation idempotent: a repeated
     * call with the same key returns the existing order instead of duplicating it.
     *
     * @param  array<string, mixed>  $data
     */
    public function raiseWorkOrder(array $data): WorkOrder
    {
        $sourceKey = $data['source_key'] ?? null;
        if ($sourceKey !== null) {
            $existing = WorkOrder::query()->where('source_key', $sourceKey)->first();
            if ($existing !== null) {
                return $existing;
            }
        }

        $assetId = $this->resolveAssetId($data['asset_id'] ?? null);
        $assigneeId = $this->resolveAssigneeId($data['assigned_to'] ?? null);

        $order = WorkOrder::create([
            'reference' => $this->nextReference(),
            'asset_id' => $assetId,
            'assigned_to' => $assigneeId,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'category' => $data['category'] ?? 'general',
            'priority' => $data['priority'] ?? 'medium',
            'status' => $assigneeId !== null ? 'assigned' : 'open',
            'location' => $data['location'] ?? null,
            'source_key' => $sourceKey,
            'reported_by' => $data['reported_by'] ?? null,
            'due_at' => $data['due_at'] ?? null,
        ]);

        Audit::record('maintenance.work_order.raised', $order->tenant_id, 'maintenance_work_order', (string) $order->id, null, [
            'reference' => $order->reference,
            'priority' => $order->priority,
        ]);

        return $order;
    }

    /** Assign (or reassign) a work order to an employee. */
    public function assign(WorkOrder $order, Employee $employee): WorkOrder
    {
        $this->guardMutable($order);

        $order->assigned_to = $employee->id;
        if ($order->status === 'open') {
            $order->status = 'assigned';
        }
        $order->save();

        Audit::record('maintenance.work_order.assigned', $order->tenant_id, 'maintenance_work_order', (string) $order->id, null, [
            'assigned_to' => $employee->id,
        ]);

        return $order;
    }

    /**
     * Move a work order to a new status, enforcing the lifecycle. Setting the
     * status to resolved/closed stamps the corresponding timestamp.
     *
     * @param  array<string, mixed>  $meta
     */
    public function transition(WorkOrder $order, string $status, array $meta = []): WorkOrder
    {
        if (! $order->canTransitionTo($status)) {
            throw new MaintenanceException(
                "Cannot move work order {$order->reference} from {$order->status} to {$status}."
            );
        }

        $from = $order->status;
        $order->status = $status;

        if ($status === 'resolved') {
            $order->resolved_at = now();
            if (isset($meta['resolution'])) {
                $order->resolution = $meta['resolution'];
            }
            if (array_key_exists('cost_minor', $meta)) {
                $order->cost_minor = $meta['cost_minor'];
            }
        }

        if ($status === 'closed') {
            $order->closed_at = now();
            // Closing a preventive order updates the asset's service dates.
            $this->completeAssetService($order);
        }

        if ($status === 'in_progress' && in_array($from, ['resolved'], true)) {
            // Re-opened: clear the resolution stamps.
            $order->resolved_at = null;
            $order->closed_at = null;
        }

        $order->save();

        Audit::record('maintenance.work_order.transitioned', $order->tenant_id, 'maintenance_work_order', (string) $order->id, null, [
            'from' => $from,
            'to' => $status,
        ]);

        return $order;
    }

    /**
     * Generate preventive work orders for every asset whose next service date is
     * due on/before $asOf. Idempotent per asset per due date via source_key, so a
     * repeated run (or an overlapping scheduler) never duplicates orders.
     *
     * @return int number of work orders created
     */
    public function generateDuePreventiveOrders(?Carbon $asOf = null): int
    {
        $asOf = $asOf ?? now();
        $created = 0;

        $due = MaintenanceAsset::query()
            ->whereNotNull('service_interval_days')
            ->whereNotNull('next_service_on')
            ->whereDate('next_service_on', '<=', $asOf->toDateString())
            ->whereNotIn('status', ['retired'])
            ->get();

        foreach ($due as $asset) {
            $sourceKey = 'pm:'.$asset->id.':'.Carbon::parse($asset->next_service_on)->toDateString();

            $order = $this->raiseWorkOrder([
                'asset_id' => $asset->id,
                'title' => 'Preventive service: '.$asset->name,
                'category' => 'preventive',
                'priority' => $asset->status === 'out_of_service' ? 'high' : 'medium',
                'location' => $asset->location,
                'source_key' => $sourceKey,
                'reported_by' => 'system:preventive',
            ]);

            if ($order->wasRecentlyCreated) {
                $created++;
                // Advance the schedule so the next cycle lands one interval ahead.
                $asset->next_service_on = Carbon::parse($asset->next_service_on)
                    ->addDays((int) $asset->service_interval_days);
                $asset->save();
            }
        }

        return $created;
    }

    private function completeAssetService(WorkOrder $order): void
    {
        if ($order->category !== 'preventive' || $order->asset_id === null) {
            return;
        }
        $asset = MaintenanceAsset::query()->find($order->asset_id);
        if ($asset === null) {
            return;
        }
        $asset->last_serviced_on = now()->toDateString();
        if ($asset->hasPreventiveSchedule()) {
            $asset->next_service_on = now()->addDays((int) $asset->service_interval_days)->toDateString();
        }
        $asset->save();
    }

    private function guardMutable(WorkOrder $order): void
    {
        if (in_array($order->status, WorkOrder::TERMINAL_STATES, true)) {
            throw new MaintenanceException("Work order {$order->reference} is {$order->status} and cannot be changed.");
        }
    }

    /** @param array<string, mixed> $data */
    private function computeNextService(array $data): ?string
    {
        if (! empty($data['next_service_on'])) {
            return Carbon::parse($data['next_service_on'])->toDateString();
        }
        $interval = $data['service_interval_days'] ?? null;
        if ($interval) {
            $from = ! empty($data['last_serviced_on']) ? Carbon::parse($data['last_serviced_on']) : now();

            return $from->copy()->addDays((int) $interval)->toDateString();
        }

        return null;
    }

    private function resolveAssetId(mixed $assetId): ?int
    {
        if ($assetId === null) {
            return null;
        }

        // Scoped lookup: an id from another tenant resolves to null, never a raw FK error.
        return MaintenanceAsset::query()->whereKey($assetId)->value('id');
    }

    private function resolveAssigneeId(mixed $assigneeId): ?int
    {
        if ($assigneeId === null) {
            return null;
        }

        return Employee::query()->whereKey($assigneeId)->value('id');
    }

    /**
     * Next per-tenant work-order reference, WO-00001, allocated under a row lock
     * so concurrent raises never collide on the unique (tenant_id, reference).
     */
    private function nextReference(): string
    {
        return DB::transaction(function () {
            $last = WorkOrder::query()
                ->lockForUpdate()
                ->orderByDesc('id')
                ->value('reference');

            $n = 0;
            if ($last !== null && Str::startsWith($last, 'WO-')) {
                $n = (int) Str::after($last, 'WO-');
            }

            return 'WO-'.str_pad((string) ($n + 1), 5, '0', STR_PAD_LEFT);
        });
    }
}
