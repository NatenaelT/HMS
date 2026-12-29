<?php

declare(strict_types=1);

namespace App\Domain\Hr\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayRun extends Model
{
    use BelongsToTenant;

    protected $attributes = ['status' => 'draft'];

    protected $fillable = ['tenant_id', 'period_label', 'period_start', 'period_end', 'status', 'source_key'];

    protected $casts = ['period_start' => 'date', 'period_end' => 'date'];

    public function slips(): HasMany
    {
        return $this->hasMany(PaySlip::class);
    }
}
