<?php

declare(strict_types=1);

namespace App\Domain\Vip\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A dated note on a VIP guest profile. */
class VipGuestNote extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'vip_guest_id', 'body', 'author'];

    public function guest(): BelongsTo
    {
        return $this->belongsTo(VipGuest::class, 'vip_guest_id');
    }
}
