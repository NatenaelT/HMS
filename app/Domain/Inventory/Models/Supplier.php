<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    use BelongsToTenant;

    protected $attributes = ['is_active' => true];

    protected $fillable = ['tenant_id', 'name', 'contact', 'terms', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
