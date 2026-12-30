<?php

declare(strict_types=1);

namespace App\Domain\Sales\Models;

use App\Domain\Commercial\Models\PlanVersion;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A sales opportunity on the pipeline (spec §27). */
class Opportunity extends Model
{
    protected $table = 'sales_opportunities';

    protected $fillable = [
        'lead_id', 'name', 'stage', 'estimated_value_minor', 'currency',
        'plan_version_id', 'owner_id', 'tenant_id', 'lost_reason', 'won_at', 'lost_at',
    ];

    protected $casts = [
        'estimated_value_minor' => 'integer',
        'won_at' => 'datetime',
        'lost_at' => 'datetime',
    ];

    public const STAGES = ['prospecting', 'quotation', 'negotiation', 'won', 'lost'];

    public const TERMINAL_STAGES = ['won', 'lost'];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function planVersion(): BelongsTo
    {
        return $this->belongsTo(PlanVersion::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class);
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    public function isWon(): bool
    {
        return $this->stage === 'won';
    }

    public function isConverted(): bool
    {
        return $this->tenant_id !== null;
    }
}
