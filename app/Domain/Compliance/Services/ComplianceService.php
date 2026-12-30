<?php

declare(strict_types=1);

namespace App\Domain\Compliance\Services;

use App\Domain\Access\Audit;
use App\Domain\Compliance\Exceptions\ComplianceException;
use App\Domain\Compliance\Models\ComplianceAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Quality & compliance domain service. Runs inside the active tenant context;
 * every mutation is audited. Completing an audit (passed/failed) stamps the
 * completion time and records the score.
 */
class ComplianceService
{
    /** @param array<string, mixed> $data */
    public function scheduleAudit(array $data): ComplianceAudit
    {
        $audit = ComplianceAudit::create([
            'reference' => $this->nextReference(),
            'title' => $data['title'],
            'type' => $data['type'] ?? 'internal',
            'status' => 'scheduled',
            'auditor' => $data['auditor'] ?? null,
            'scheduled_for' => $data['scheduled_for'] ?? null,
        ]);

        Audit::record('compliance.audit.scheduled', $audit->tenant_id, 'compliance_audit', (string) $audit->id, null, [
            'reference' => $audit->reference,
        ]);

        return $audit;
    }

    /** @param array<string, mixed> $meta */
    public function transition(ComplianceAudit $audit, string $status, array $meta = []): ComplianceAudit
    {
        if (! $audit->canTransitionTo($status)) {
            throw new ComplianceException(
                "Cannot move audit {$audit->reference} from {$audit->status} to {$status}."
            );
        }

        $from = $audit->status;
        $audit->status = $status;

        if (in_array($status, ['passed', 'failed'], true)) {
            $audit->completed_at = now();
            if (array_key_exists('score', $meta) && $meta['score'] !== null) {
                $audit->score = max(0, min(100, (int) $meta['score']));
            }
            if (isset($meta['findings'])) {
                $audit->findings = $meta['findings'];
            }
        }

        if ($status === 'in_progress' && in_array($from, ['passed', 'failed'], true)) {
            $audit->completed_at = null; // reopened
        }

        $audit->save();

        Audit::record('compliance.audit.transitioned', $audit->tenant_id, 'compliance_audit', (string) $audit->id, null, [
            'from' => $from,
            'to' => $status,
        ]);

        return $audit;
    }

    private function nextReference(): string
    {
        return DB::transaction(function () {
            $last = ComplianceAudit::query()->lockForUpdate()->orderByDesc('id')->value('reference');
            $n = ($last !== null && Str::startsWith($last, 'QA-')) ? (int) Str::after($last, 'QA-') : 0;

            return 'QA-'.str_pad((string) ($n + 1), 5, '0', STR_PAD_LEFT);
        });
    }
}
