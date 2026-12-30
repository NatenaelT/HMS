<?php

declare(strict_types=1);

namespace App\Domain\Sales;

use App\Domain\Access\Audit;
use App\Domain\Sales\Exceptions\SalesException;
use App\Domain\Sales\Models\Contract;
use App\Domain\Sales\Models\Lead;
use App\Domain\Sales\Models\Opportunity;
use App\Domain\Sales\Models\Quotation;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantProvisioner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Betanor sales pipeline (spec §27, §28): lead -> opportunity -> quotation /
 * contract -> won -> provisioned tenant. Platform-global; distinct from the
 * per-tenant guest CRM. Stage transitions are guarded, quotation totals are
 * computed on the server, and winning-to-tenant conversion is idempotent (it
 * reuses the provisioner's idempotency key, so a retry never double-provisions).
 */
final class SalesPipelineService
{
    /** Forward stage moves; `lost` is reachable from any live stage, `won` only near close. */
    private const STAGE_FLOW = [
        'prospecting' => ['quotation', 'negotiation', 'lost'],
        'quotation' => ['negotiation', 'won', 'lost'],
        'negotiation' => ['won', 'lost'],
    ];

    public function __construct(private readonly TenantProvisioner $provisioner) {}

    public function createLead(array $data): Lead
    {
        $lead = Lead::create($data + ['status' => 'new']);
        Audit::record('sales.lead.created', null, 'sales_lead', (string) $lead->id, scope: 'platform');

        return $lead;
    }

    public function qualifyLead(Lead $lead): Lead
    {
        if ($lead->status === 'disqualified') {
            throw new SalesException('A disqualified lead cannot be qualified.');
        }
        $lead->update(['status' => 'qualified', 'qualified_at' => now()]);
        Audit::record('sales.lead.qualified', null, 'sales_lead', (string) $lead->id, scope: 'platform');

        return $lead->refresh();
    }

    public function disqualifyLead(Lead $lead, ?string $reason = null): Lead
    {
        $lead->update(['status' => 'disqualified', 'notes' => $reason ?? $lead->notes]);
        Audit::record('sales.lead.disqualified', null, 'sales_lead', (string) $lead->id, reason: $reason, scope: 'platform');

        return $lead->refresh();
    }

    public function openOpportunity(Lead $lead, array $data): Opportunity
    {
        if (! in_array($lead->status, ['qualified', 'contacted'], true)) {
            throw new SalesException('Only a qualified or contacted lead can become an opportunity.');
        }

        $opportunity = Opportunity::create([
            'lead_id' => $lead->id,
            'name' => $data['name'] ?? ($lead->company_name.' opportunity'),
            'stage' => 'prospecting',
            'estimated_value_minor' => $data['estimated_value_minor'] ?? 0,
            'currency' => $data['currency'] ?? 'ETB',
            'plan_version_id' => $data['plan_version_id'] ?? null,
            'owner_id' => $data['owner_id'] ?? $lead->owner_id,
        ]);

        Audit::record('sales.opportunity.opened', null, 'sales_opportunity', (string) $opportunity->id, scope: 'platform');

        return $opportunity;
    }

    public function advanceStage(Opportunity $opportunity, string $stage): Opportunity
    {
        if ($opportunity->stage === $stage) {
            return $opportunity;
        }
        $allowed = self::STAGE_FLOW[$opportunity->stage] ?? [];
        if (! in_array($stage, $allowed, true)) {
            throw new SalesException("Cannot move opportunity from {$opportunity->stage} to {$stage}.");
        }

        return match ($stage) {
            'won' => $this->markWon($opportunity),
            'lost' => $this->markLost($opportunity),
            default => tap($opportunity)->update(['stage' => $stage])->refresh(),
        };
    }

    public function markWon(Opportunity $opportunity): Opportunity
    {
        if (in_array($opportunity->stage, Opportunity::TERMINAL_STAGES, true)) {
            throw new SalesException('This opportunity is already closed.');
        }
        $opportunity->update(['stage' => 'won', 'won_at' => now()]);
        Audit::record('sales.opportunity.won', null, 'sales_opportunity', (string) $opportunity->id, scope: 'platform');

        return $opportunity->refresh();
    }

    public function markLost(Opportunity $opportunity, ?string $reason = null): Opportunity
    {
        if ($opportunity->isConverted()) {
            throw new SalesException('A converted opportunity cannot be marked lost.');
        }
        $opportunity->update(['stage' => 'lost', 'lost_at' => now(), 'lost_reason' => $reason]);
        Audit::record('sales.opportunity.lost', null, 'sales_opportunity', (string) $opportunity->id, reason: $reason, scope: 'platform');

        return $opportunity->refresh();
    }

    /**
     * Build a server-priced quotation (spec §28). Line totals are computed here;
     * the caller never supplies a total it can tamper with.
     *
     * @param  array<int, array{label: string, quantity?: int, unit_minor: int}>  $items
     */
    public function createQuotation(Opportunity $opportunity, array $items, int $discountMinor = 0, ?string $validUntil = null, ?string $notes = null): Quotation
    {
        if ($items === []) {
            throw new SalesException('A quotation needs at least one line item.');
        }

        $lines = [];
        $subtotal = 0;
        foreach ($items as $item) {
            $qty = max(1, (int) ($item['quantity'] ?? 1));
            $unit = (int) $item['unit_minor'];
            if ($unit < 0) {
                throw new SalesException('Line prices cannot be negative.');
            }
            $lineTotal = $qty * $unit;
            $subtotal += $lineTotal;
            $lines[] = [
                'label' => (string) $item['label'],
                'quantity' => $qty,
                'unit_minor' => $unit,
                'total_minor' => $lineTotal,
            ];
        }

        $discountMinor = max(0, min($discountMinor, $subtotal));
        $total = $subtotal - $discountMinor;

        $quotation = Quotation::create([
            'opportunity_id' => $opportunity->id,
            'reference' => 'QUO-'.now()->format('ymd').'-'.Str::upper(Str::random(5)),
            'status' => 'draft',
            'line_items' => $lines,
            'subtotal_minor' => $subtotal,
            'discount_minor' => $discountMinor,
            'total_minor' => $total,
            'currency' => $opportunity->currency,
            'valid_until' => $validUntil,
            'notes' => $notes,
        ]);

        Audit::record('sales.quotation.created', null, 'sales_quotation', (string) $quotation->id, scope: 'platform', changes: ['total_minor' => $total]);

        return $quotation;
    }

    public function sendQuotation(Quotation $quotation): Quotation
    {
        if ($quotation->status !== 'draft') {
            throw new SalesException('Only a draft quotation can be sent.');
        }
        $quotation->update(['status' => 'sent', 'sent_at' => now()]);

        return $quotation->refresh();
    }

    public function decideQuotation(Quotation $quotation, bool $accepted): Quotation
    {
        if ($quotation->status !== 'sent') {
            throw new SalesException('Only a sent quotation can be accepted or rejected.');
        }
        $quotation->update(['status' => $accepted ? 'accepted' : 'rejected', 'decided_at' => now()]);
        Audit::record('sales.quotation.'.($accepted ? 'accepted' : 'rejected'), null, 'sales_quotation', (string) $quotation->id, scope: 'platform');

        return $quotation->refresh();
    }

    public function createContract(Opportunity $opportunity, array $data, ?Quotation $quotation = null): Contract
    {
        $contract = Contract::create([
            'opportunity_id' => $opportunity->id,
            'quotation_id' => $quotation?->id,
            'reference' => 'CON-'.now()->format('ymd').'-'.Str::upper(Str::random(5)),
            'status' => 'draft',
            'value_minor' => $data['value_minor'] ?? ($quotation?->total_minor ?? 0),
            'currency' => $data['currency'] ?? $opportunity->currency,
            'term_start' => $data['term_start'] ?? null,
            'term_end' => $data['term_end'] ?? null,
            'attachment_path' => $data['attachment_path'] ?? null,
            'terms' => $data['terms'] ?? null,
        ]);

        Audit::record('sales.contract.created', null, 'sales_contract', (string) $contract->id, scope: 'platform');

        return $contract;
    }

    public function signContract(Contract $contract): Contract
    {
        if (in_array($contract->status, ['signed', 'active'], true)) {
            return $contract; // idempotent
        }
        $contract->update(['status' => 'signed', 'signed_at' => now()]);
        Audit::record('sales.contract.signed', null, 'sales_contract', (string) $contract->id, scope: 'platform');

        return $contract->refresh();
    }

    /**
     * Convert a WON opportunity into a live tenant (spec §27). Idempotent: a
     * second call returns the same tenant instead of provisioning again.
     *
     * @param  array<string, mixed>  $provisioningData  name/slug/owner_email/plan_version_id/...
     */
    public function convertToTenant(Opportunity $opportunity, array $provisioningData, ?int $actorId = null): Tenant
    {
        if (! $opportunity->isWon()) {
            throw new SalesException('Only a won opportunity can be converted to a tenant.');
        }
        if ($opportunity->isConverted()) {
            return $opportunity->tenant; // already converted — no second provisioning
        }

        return DB::transaction(function () use ($opportunity, $provisioningData, $actorId) {
            $data = $provisioningData + [
                'name' => $opportunity->lead->company_name,
                'plan_version_id' => $opportunity->plan_version_id,
                'default_locale' => 'en',
                'timezone' => 'Africa/Addis_Ababa',
                'currency' => $opportunity->currency,
            ];

            // Deterministic idempotency key: the same opportunity never provisions twice.
            $record = $this->provisioner->provisionWithRecord($data, 'sales-opp-'.$opportunity->id, $actorId);

            if (! $record->isComplete() || $record->tenant_id === null) {
                throw new SalesException('Tenant provisioning did not complete: '.($record->error ?? 'unknown error'));
            }

            $opportunity->update(['tenant_id' => $record->tenant_id]);
            $opportunity->lead->update(['status' => 'converted']);

            Audit::record('sales.opportunity.converted', null, 'sales_opportunity', (string) $opportunity->id, scope: 'platform', changes: ['tenant_id' => $record->tenant_id]);

            return Tenant::findOrFail($record->tenant_id);
        });
    }
}
