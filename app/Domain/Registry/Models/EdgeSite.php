<?php

declare(strict_types=1);

namespace App\Domain\Registry\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EdgeSite extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'property_id', 'name', 'local_host',
        'status', 'cert_fingerprint', 'last_sync_at',
    ];

    protected $casts = ['last_sync_at' => 'datetime'];

    public function devices(): HasMany
    {
        return $this->hasMany(DeviceEnrollment::class);
    }
}
