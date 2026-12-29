<?php

declare(strict_types=1);

namespace App\Domain\Deposits\Services;

use App\Domain\Commercial\QuotaService;
use App\Domain\Deposits\Exceptions\DepositException;
use App\Domain\Deposits\Models\Deposit;
use App\Domain\Deposits\Models\DepositTransaction;
use App\Domain\Finance\ChartOfAccounts;
use App\Domain\Finance\Services\LedgerService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Deposits held against a reservation or event booking (Phase 9). Paid balance
 * is Σ transactions; payments and refunds are idempotent on source_key. When the
 * tenant has the finance entitlement, each movement posts to the subledger as a
 * 'Deposits held' LIABILITY (code 2200) — never revenue — so it is recognised
 * only when the stay/event later consumes it.
 */
class DepositService
{
    /** Deposits-held liability account. */
    private const LIABILITY = '2200';

    public function __construct(
        private readonly TenantContext $context,
        private readonly QuotaService $quota,
        private readonly LedgerService $ledger,
    ) {}

    public function require(string $holderType, int $holderId, int $requiredMinor): Deposit
    {
        if ($requiredMinor < 0) {
            throw new DepositException('Required deposit cannot be negative.');
        }

        $deposit = Deposit::firstOrNew([
            'tenant_id' => $this->context->id(),
            'holder_type' => $holderType,
            'holder_id' => $holderId,
        ]);
        $deposit->required_minor = $requiredMinor;
        $deposit->status = $this->statusFor($deposit, $this->paid($deposit->exists ? $deposit : null));
        $deposit->save();

        return $deposit;
    }

    public function paid(?Deposit $deposit): int
    {
        if ($deposit === null || ! $deposit->exists) {
            return 0;
        }

        return (int) DepositTransaction::query()->where('deposit_id', $deposit->id)->sum('amount_minor');
    }

    public function isSatisfied(Deposit $deposit): bool
    {
        return $this->paid($deposit) >= $deposit->required_minor && $deposit->required_minor > 0;
    }

    public function pay(Deposit $deposit, int $amountMinor, string $method, string $sourceKey): DepositTransaction
    {
        if ($amountMinor <= 0) {
            throw new DepositException('Deposit payment must be positive.');
        }
        if ($this->paid($deposit) + $amountMinor > $deposit->required_minor) {
            throw new DepositException('Payment exceeds the required deposit.');
        }

        return $this->move($deposit, $amountMinor, 'payment', $method, $sourceKey);
    }

    public function refund(Deposit $deposit, int $amountMinor, string $method, string $sourceKey): DepositTransaction
    {
        if ($amountMinor <= 0) {
            throw new DepositException('Refund must be positive.');
        }
        if ($amountMinor > $this->paid($deposit)) {
            throw new DepositException('Refund exceeds the held deposit.');
        }

        return $this->move($deposit, -$amountMinor, 'refund', $method, $sourceKey);
    }

    private function move(Deposit $deposit, int $signedAmount, string $type, string $method, string $sourceKey): DepositTransaction
    {
        $existing = DepositTransaction::query()->where('source_key', $sourceKey)->first();
        if ($existing !== null) {
            return $existing; // idempotent replay
        }

        return DB::transaction(function () use ($deposit, $signedAmount, $type, $method, $sourceKey) {
            $txn = DepositTransaction::create([
                'tenant_id' => $deposit->tenant_id,
                'deposit_id' => $deposit->id,
                'amount_minor' => $signedAmount,
                'type' => $type,
                'method' => $method,
                'source_key' => $sourceKey,
                'occurred_at' => now(),
            ]);

            $deposit->update(['status' => $this->statusFor($deposit, $this->paid($deposit))]);

            $this->postToLedger($deposit, $signedAmount, $method, $sourceKey);

            return $txn;
        });
    }

    private function postToLedger(Deposit $deposit, int $signedAmount, string $method, string $sourceKey): void
    {
        if (! $this->quota->isFeatureEnabled($this->context->tenant(), 'finance')) {
            return;
        }

        $tender = ChartOfAccounts::tenderAccount($method);
        $amount = abs($signedAmount);

        // Payment: Dr tender (cash in), Cr deposits-held liability.
        // Refund:  Dr deposits-held liability, Cr tender (cash out).
        $lines = $signedAmount > 0
            ? [['account' => $tender, 'debit' => $amount], ['account' => self::LIABILITY, 'credit' => $amount]]
            : [['account' => self::LIABILITY, 'debit' => $amount], ['account' => $tender, 'credit' => $amount]];

        $this->ledger->post(
            'deposit',
            $deposit->id,
            'Deposit '.($signedAmount > 0 ? 'received' : 'refunded').' for '.$deposit->holder_type.' #'.$deposit->holder_id,
            now(),
            'deposit:'.$sourceKey,
            $lines,
        );
    }

    private function statusFor(Deposit $deposit, int $paid): string
    {
        if ($deposit->required_minor > 0 && $paid >= $deposit->required_minor) {
            return 'held';
        }
        if ($paid > 0) {
            return 'partial';
        }

        return 'pending';
    }
}
