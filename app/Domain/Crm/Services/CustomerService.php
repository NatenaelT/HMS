<?php

declare(strict_types=1);

namespace App\Domain\Crm\Services;

use App\Domain\Access\Audit;
use App\Domain\Crm\Exceptions\CrmException;
use App\Domain\Crm\Models\Customer;
use App\Domain\Crm\Models\EventBooking;
use App\Domain\Crm\Models\Feedback;
use App\Domain\Crm\Models\LoyaltyTransaction;
use Illuminate\Support\Facades\DB;

/**
 * Customer profiles and duplicate merge (CRM-01). Merge preserves all
 * transaction references by re-pointing them to the surviving customer, marks
 * the duplicate as merged, and writes an audit record. Tenant-scoped throughout,
 * so there is no cross-tenant customer access.
 */
class CustomerService
{
    public function merge(Customer $primary, Customer $duplicate, ?string $reason = null): Customer
    {
        if ($primary->id === $duplicate->id) {
            throw new CrmException('Cannot merge a customer into itself.');
        }
        if ($duplicate->isMerged()) {
            throw new CrmException('That customer has already been merged.');
        }

        return DB::transaction(function () use ($primary, $duplicate, $reason) {
            foreach ([LoyaltyTransaction::class, Feedback::class, EventBooking::class] as $model) {
                $model::query()->where('customer_id', $duplicate->id)->update(['customer_id' => $primary->id]);
            }

            // Carry consent forward conservatively: service consent persists,
            // marketing requires an explicit opt-in on either record.
            $primary->update([
                'consent_marketing' => $primary->consent_marketing || $duplicate->consent_marketing,
                'consent_service' => $primary->consent_service || $duplicate->consent_service,
            ]);

            $duplicate->update(['merged_into_id' => $primary->id]);

            Audit::record(
                'crm.customer.merged',
                tenantId: $primary->tenant_id,
                resourceType: 'customer',
                resourceId: (string) $primary->id,
                reason: $reason,
                changes: ['merged_from' => $duplicate->id],
            );

            return $primary->refresh();
        });
    }
}
