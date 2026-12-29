<?php

declare(strict_types=1);

namespace App\Domain\Crm\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Coupon extends Model
{
    use BelongsToTenant;

    protected $attributes = ['times_redeemed' => 0, 'is_active' => true];

    protected $fillable = [
        'tenant_id', 'code', 'kind', 'value', 'max_redemptions',
        'times_redeemed', 'starts_on', 'expires_on', 'is_active',
    ];

    protected $casts = [
        'value' => 'integer',
        'max_redemptions' => 'integer',
        'times_redeemed' => 'integer',
        'starts_on' => 'date',
        'expires_on' => 'date',
        'is_active' => 'boolean',
    ];

    public function isRedeemable(?Carbon $on = null): bool
    {
        $on ??= now();

        if (! $this->is_active) {
            return false;
        }
        if ($this->starts_on !== null && $on->lt($this->starts_on)) {
            return false;
        }
        if ($this->expires_on !== null && $on->gt($this->expires_on)) {
            return false;
        }
        if ($this->max_redemptions !== null && $this->times_redeemed >= $this->max_redemptions) {
            return false;
        }

        return true;
    }
}
