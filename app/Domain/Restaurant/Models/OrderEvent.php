<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class OrderEvent extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $fillable = ['tenant_id', 'order_id', 'type', 'actor_id', 'data', 'occurred_at'];

    protected $casts = ['data' => 'array', 'occurred_at' => 'datetime'];
}
