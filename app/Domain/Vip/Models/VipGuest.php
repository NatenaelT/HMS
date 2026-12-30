<?php

declare(strict_types=1);

namespace App\Domain\Vip\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A VIP guest profile with a recognition tier and preferences. */
class VipGuest extends Model
{
    use BelongsToTenant;

    public const TIERS = ['silver', 'gold', 'platinum', 'diamond'];

    protected $attributes = ['tier' => 'silver', 'alert_on_arrival' => true, 'active' => true];

    protected $fillable = [
        'tenant_id', 'name', 'email', 'phone', 'tier',
        'preferences', 'alert_on_arrival', 'active',
    ];

    protected $casts = ['alert_on_arrival' => 'boolean', 'active' => 'boolean'];

    public function notes(): HasMany
    {
        return $this->hasMany(VipGuestNote::class);
    }
}
