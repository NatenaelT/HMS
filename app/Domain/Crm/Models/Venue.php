<?php

declare(strict_types=1);

namespace App\Domain\Crm\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Venue extends Model
{
    use BelongsToTenant;

    protected $attributes = ['capacity' => 0, 'is_active' => true];

    protected $fillable = ['tenant_id', 'property_id', 'name', 'capacity', 'is_active'];

    protected $casts = ['capacity' => 'integer', 'is_active' => 'boolean'];
}
