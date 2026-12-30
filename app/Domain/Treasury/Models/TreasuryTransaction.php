<?php

declare(strict_types=1);

namespace App\Domain\Treasury\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A single treasury movement (in or out) against an account. */
class TreasuryTransaction extends Model
{
    use BelongsToTenant;

    public const DIRECTIONS = ['in', 'out'];

    public const CATEGORIES = ['general', 'deposit', 'withdrawal', 'transfer', 'fee'];

    protected $attributes = [
        'category' => 'general',
        'reconciled' => false,
    ];

    protected $fillable = [
        'tenant_id', 'treasury_account_id', 'direction', 'amount_minor', 'category',
        'reference', 'transfer_group', 'reconciled', 'occurred_on', 'notes',
    ];

    protected $casts = [
        'amount_minor' => 'integer',
        'reconciled' => 'boolean',
        'occurred_on' => 'date',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(TreasuryAccount::class, 'treasury_account_id');
    }
}
