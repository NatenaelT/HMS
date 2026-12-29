<?php

declare(strict_types=1);

namespace App\Domain\Crm\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class LoyaltyTransaction extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'customer_id', 'points', 'type', 'reference', 'source_key', 'occurred_at'];

    protected $casts = ['points' => 'integer', 'occurred_at' => 'datetime'];
}
