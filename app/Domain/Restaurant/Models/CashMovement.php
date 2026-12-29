<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class CashMovement extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'shift_id', 'type', 'amount_minor', 'reason'];

    protected $casts = ['amount_minor' => 'integer'];
}
