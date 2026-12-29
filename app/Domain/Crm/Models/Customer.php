<?php

declare(strict_types=1);

namespace App\Domain\Crm\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    use BelongsToTenant;

    protected $attributes = ['consent_marketing' => false, 'consent_service' => true];

    protected $fillable = [
        'tenant_id', 'name', 'email', 'phone',
        'consent_marketing', 'consent_service', 'merged_into_id',
    ];

    protected $casts = ['consent_marketing' => 'boolean', 'consent_service' => 'boolean'];

    public function loyaltyTransactions(): HasMany
    {
        return $this->hasMany(LoyaltyTransaction::class);
    }

    public function isMerged(): bool
    {
        return $this->merged_into_id !== null;
    }
}
