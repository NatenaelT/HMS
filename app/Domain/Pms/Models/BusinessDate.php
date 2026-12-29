<?php

declare(strict_types=1);

namespace App\Domain\Pms\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class BusinessDate extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'property_id', 'business_date'];

    protected $casts = ['business_date' => 'date'];
}
