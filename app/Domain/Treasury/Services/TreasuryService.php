<?php

declare(strict_types=1);

namespace App\Domain\Treasury\Services;

use App\Domain\Access\Audit;
use App\Domain\Treasury\Exceptions\TreasuryException;
use App\Domain\Treasury\Models\TreasuryAccount;
use App\Domain\Treasury\Models\TreasuryTransaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cash & treasury domain service. Runs inside the active tenant context; every
 * mutation is audited. A transfer is two linked legs (out of one account, in to
 * the other) sharing a transfer_group so it reconciles to zero net.
 */
class TreasuryService
{
    /** @param array<string, mixed> $data */
    public function openAccount(array $data): TreasuryAccount
    {
        $account = TreasuryAccount::create([
            'name' => $data['name'],
            'type' => $data['type'] ?? 'cash',
            'reference' => $data['reference'] ?? null,
            'currency' => strtoupper($data['currency'] ?? 'ETB'),
            'opening_balance_minor' => (int) ($data['opening_balance_minor'] ?? 0),
            'active' => (bool) ($data['active'] ?? true),
        ]);

        Audit::record('treasury.account.opened', $account->tenant_id, 'treasury_account', (string) $account->id, null, [
            'name' => $account->name,
        ]);

        return $account;
    }

    /** @param array<string, mixed> $data */
    public function recordTransaction(TreasuryAccount $account, array $data): TreasuryTransaction
    {
        $amount = (int) ($data['amount_minor'] ?? 0);
        if ($amount <= 0) {
            throw new TreasuryException('Transaction amount must be positive.');
        }
        $direction = $data['direction'] ?? 'in';
        if (! in_array($direction, TreasuryTransaction::DIRECTIONS, true)) {
            throw new TreasuryException('Invalid direction.');
        }

        $txn = $account->transactions()->create([
            'direction' => $direction,
            'amount_minor' => $amount,
            'category' => $data['category'] ?? 'general',
            'reference' => $data['reference'] ?? null,
            'occurred_on' => isset($data['occurred_on']) ? Carbon::parse($data['occurred_on'])->toDateString() : now()->toDateString(),
            'notes' => $data['notes'] ?? null,
        ]);

        Audit::record('treasury.transaction.recorded', $txn->tenant_id, 'treasury_transaction', (string) $txn->id, null, [
            'direction' => $direction,
            'amount_minor' => $amount,
        ]);

        return $txn;
    }

    /** Move funds between two of the tenant's accounts as a linked pair of legs. */
    public function transfer(TreasuryAccount $from, TreasuryAccount $to, int $amountMinor, ?string $occurredOn = null, ?string $reference = null): string
    {
        if ($amountMinor <= 0) {
            throw new TreasuryException('Transfer amount must be positive.');
        }
        if ($from->id === $to->id) {
            throw new TreasuryException('Cannot transfer to the same account.');
        }

        $group = 'xfer:'.Str::uuid()->toString();
        $date = $occurredOn ? Carbon::parse($occurredOn)->toDateString() : now()->toDateString();

        DB::transaction(function () use ($from, $to, $amountMinor, $group, $date, $reference) {
            $from->transactions()->create([
                'direction' => 'out', 'amount_minor' => $amountMinor, 'category' => 'transfer',
                'reference' => $reference, 'transfer_group' => $group, 'occurred_on' => $date,
            ]);
            $to->transactions()->create([
                'direction' => 'in', 'amount_minor' => $amountMinor, 'category' => 'transfer',
                'reference' => $reference, 'transfer_group' => $group, 'occurred_on' => $date,
            ]);
        });

        Audit::record('treasury.transfer', $from->tenant_id, 'treasury_account', (string) $from->id, null, [
            'to' => $to->id, 'amount_minor' => $amountMinor, 'group' => $group,
        ]);

        return $group;
    }
}
