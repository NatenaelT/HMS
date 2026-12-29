<?php

declare(strict_types=1);

namespace App\Domain\Finance\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class LedgerAccount extends Model
{
    use BelongsToTenant;

    protected $attributes = ['is_active' => true];

    protected $fillable = ['tenant_id', 'code', 'name', 'type', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
