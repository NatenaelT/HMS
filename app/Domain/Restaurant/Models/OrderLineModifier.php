<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class OrderLineModifier extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'order_line_id', 'modifier_id', 'name', 'price_delta_minor'];

    protected $casts = ['price_delta_minor' => 'integer'];
}
