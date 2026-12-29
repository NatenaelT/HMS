<?php

declare(strict_types=1);

namespace App\Domain\Registry\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class DeviceEnrollment extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'edge_site_id', 'type', 'name', 'key_fingerprint', 'status',
    ];
}
