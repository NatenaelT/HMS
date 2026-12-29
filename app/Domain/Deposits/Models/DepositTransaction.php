<?php

declare(strict_types=1);

namespace App\Domain\Deposits\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class DepositTransaction extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'deposit_id', 'amount_minor', 'type', 'method', 'source_key', 'occurred_at'];

    protected $casts = ['amount_minor' => 'integer', 'occurred_at' => 'datetime'];
}
