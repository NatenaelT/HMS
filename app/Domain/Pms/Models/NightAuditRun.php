<?php

declare(strict_types=1);

namespace App\Domain\Pms\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class NightAuditRun extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'property_id', 'business_date', 'charges_posted', 'exceptions', 'ran_at'];

    protected $casts = [
        'business_date' => 'date',
        'charges_posted' => 'integer',
        'exceptions' => 'array',
        'ran_at' => 'datetime',
    ];
}
