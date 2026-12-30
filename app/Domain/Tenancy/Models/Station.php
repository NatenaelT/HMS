<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Station extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'outlet_id', 'name', 'type', 'status'];

    public const TYPES = ['kitchen' => 'Kitchen', 'bar' => 'Bar', 'service' => 'Service'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }
}
