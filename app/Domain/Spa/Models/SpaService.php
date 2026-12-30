<?php

declare(strict_types=1);

namespace App\Domain\Spa\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A bookable spa treatment with a duration and price. */
class SpaService extends Model
{
    use BelongsToTenant;

    protected $attributes = ['duration_minutes' => 60, 'price_minor' => 0, 'active' => true];

    protected $fillable = ['tenant_id', 'name', 'duration_minutes', 'price_minor', 'active'];

    protected $casts = ['duration_minutes' => 'integer', 'price_minor' => 'integer', 'active' => 'boolean'];

    public function appointments(): HasMany
    {
        return $this->hasMany(SpaAppointment::class);
    }
}
