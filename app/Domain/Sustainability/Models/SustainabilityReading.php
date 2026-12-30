<?php

declare(strict_types=1);

namespace App\Domain\Sustainability\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** A periodic utility/ESG meter reading for consumption reporting. */
class SustainabilityReading extends Model
{
    use BelongsToTenant;

    public const UTILITIES = ['electricity', 'water', 'gas', 'waste', 'other'];

    public const UNITS = ['kwh', 'm3', 'kg', 'l'];

    protected $attributes = [
        'utility' => 'electricity',
        'unit' => 'kwh',
        'value_units' => 0,
    ];

    protected $fillable = [
        'tenant_id', 'utility', 'location', 'value_units', 'unit',
        'period_start', 'period_end', 'recorded_by', 'notes',
    ];

    protected $casts = [
        'value_units' => 'integer',
        'period_start' => 'date',
        'period_end' => 'date',
    ];
}
