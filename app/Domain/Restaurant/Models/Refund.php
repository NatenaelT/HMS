<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Refund extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'order_id', 'payment_id', 'amount_minor', 'reason', 'approved_by'];

    protected $casts = ['amount_minor' => 'integer'];
}
