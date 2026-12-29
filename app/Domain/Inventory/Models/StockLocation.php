<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class StockLocation extends Model
{
    use BelongsToTenant;

    protected $attributes = ['type' => 'store', 'is_default' => false];

    protected $fillable = ['tenant_id', 'outlet_id', 'name', 'type', 'is_default'];

    protected $casts = ['is_default' => 'boolean'];
}
