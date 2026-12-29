<?php

declare(strict_types=1);

namespace App\Domain\Finance\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class AccountingPeriod extends Model
{
    use BelongsToTenant;

    protected $attributes = ['status' => 'open'];

    protected $fillable = ['tenant_id', 'label', 'start_date', 'end_date', 'status', 'reason', 'locked_at'];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date', 'locked_at' => 'datetime'];

    public function isLocked(): bool
    {
        return $this->status === 'locked';
    }
}
