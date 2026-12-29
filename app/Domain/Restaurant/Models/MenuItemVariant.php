<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class MenuItemVariant extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'menu_item_id', 'name', 'price_delta_minor'];

    protected $casts = ['price_delta_minor' => 'integer'];
}
