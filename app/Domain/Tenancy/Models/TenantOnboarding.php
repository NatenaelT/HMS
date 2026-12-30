<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantOnboarding extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'steps', 'completed_at', 'dismissed_at'];

    protected $casts = [
        'steps' => 'array',
        'completed_at' => 'datetime',
        'dismissed_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
