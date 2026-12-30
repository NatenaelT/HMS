<?php

declare(strict_types=1);

namespace App\Domain\Finance;

/**
 * Default chart of accounts (FIN-01). Seeded lazily per tenant; fully editable
 * afterwards — these are starting values, not hard-coded business rules.
 */
final class ChartOfAccounts
{
    /** @return array<string, array{name: string, type: string}> */
    public static function defaults(): array
    {
        return [
            '1000' => ['name' => 'Cash', 'type' => 'asset'],
            '1010' => ['name' => 'Card clearing', 'type' => 'asset'],
            '1020' => ['name' => 'Mobile money clearing', 'type' => 'asset'],
            '1030' => ['name' => 'Bank', 'type' => 'asset'],
            '1100' => ['name' => 'Accounts receivable', 'type' => 'asset'],
            '1200' => ['name' => 'Inventory', 'type' => 'asset'],
            '2000' => ['name' => 'Accounts payable', 'type' => 'liability'],
            '2200' => ['name' => 'Deposits held', 'type' => 'liability'],
            '2100' => ['name' => 'Tax payable', 'type' => 'tax'],
            '2110' => ['name' => 'PAYE payable', 'type' => 'tax'],
            '2300' => ['name' => 'Net wages payable', 'type' => 'liability'],
            '2310' => ['name' => 'Pension payable', 'type' => 'liability'],
            '4000' => ['name' => 'Room revenue', 'type' => 'revenue'],
            '4100' => ['name' => 'Food & beverage revenue', 'type' => 'revenue'],
            '4200' => ['name' => 'Other revenue', 'type' => 'revenue'],
            '5000' => ['name' => 'Cost of goods', 'type' => 'expense'],
            '5100' => ['name' => 'Salaries & wages', 'type' => 'expense'],
            '5110' => ['name' => 'Employer pension', 'type' => 'expense'],
        ];
    }

    /** Map a tender method to its clearing/cash account code. */
    public static function tenderAccount(string $method): string
    {
        return [
            'cash' => '1000',
            'card_ref' => '1010',
            'mobile' => '1020',
            'bank' => '1030',
            'room_charge' => '1100',
            'credit' => '1100',
        ][$method] ?? '1000';
    }
}
