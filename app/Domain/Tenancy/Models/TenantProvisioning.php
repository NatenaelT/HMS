<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A recorded tenant provisioning run (brief §12). Control-plane; not tenant
 * scoped. Idempotent by source_key.
 */
class TenantProvisioning extends Model
{
    protected $fillable = [
        'source_key', 'tenant_id', 'business_name', 'slug',
        'state', 'steps', 'payload', 'error', 'actor_id', 'completed_at',
    ];

    protected $casts = [
        'steps' => 'array',
        'payload' => 'array',
        'completed_at' => 'datetime',
    ];

    public const STEPS = [
        'business' => 'Business information',
        'subscription' => 'Subscription package',
        'capacity' => 'Capacity & add-ons',
        'subdomain' => 'Subdomain',
        'owner' => 'Tenant owner',
        'locale' => 'Language & timezone',
        'branding' => 'Branding & template',
        'workspace' => 'Administration workspace',
        'activation' => 'Provisioning & activation',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isComplete(): bool
    {
        return $this->state === 'completed';
    }
}
