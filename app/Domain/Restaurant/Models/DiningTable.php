<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class DiningTable extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'outlet_id', 'name', 'section', 'seats', 'status'];

    protected $casts = ['seats' => 'integer'];
}
