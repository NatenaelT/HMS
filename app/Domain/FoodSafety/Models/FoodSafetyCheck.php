<?php

declare(strict_types=1);

namespace App\Domain\FoodSafety\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** A single HACCP food-safety check record. */
class FoodSafetyCheck extends Model
{
    use BelongsToTenant;

    public const CHECK_TYPES = ['temperature', 'cleaning', 'hygiene', 'delivery', 'general'];

    protected $attributes = [
        'check_type' => 'temperature',
        'passed' => true,
    ];

    protected $fillable = [
        'tenant_id', 'area', 'check_type', 'reading_tenths', 'passed',
        'threshold_note', 'corrective_action', 'checked_by', 'notes', 'checked_at',
    ];

    protected $casts = [
        'reading_tenths' => 'integer',
        'passed' => 'boolean',
        'checked_at' => 'datetime',
    ];
}
