<?php

declare(strict_types=1);

namespace App\Domain\Spa\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A timed spa appointment with a booked -> completed lifecycle. */
class SpaAppointment extends Model
{
    use BelongsToTenant;

    public const STATUSES = ['booked', 'completed', 'cancelled', 'no_show'];

    public const TRANSITIONS = [
        'booked' => ['completed', 'cancelled', 'no_show'],
        'completed' => [],
        'cancelled' => [],
        'no_show' => [],
    ];

    protected $attributes = ['status' => 'booked', 'price_minor' => 0];

    protected $fillable = [
        'tenant_id', 'spa_service_id', 'guest_name', 'therapist',
        'scheduled_for', 'price_minor', 'status', 'notes',
    ];

    protected $casts = ['scheduled_for' => 'datetime', 'price_minor' => 'integer'];

    public function service(): BelongsTo
    {
        return $this->belongsTo(SpaService::class, 'spa_service_id');
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }
}
