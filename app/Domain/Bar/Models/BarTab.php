<?php

declare(strict_types=1);

namespace App\Domain\Bar\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A bar tab: open -> settled (or void). */
class BarTab extends Model
{
    use BelongsToTenant;

    public const TERMINAL_STATES = ['settled', 'void'];

    protected $attributes = ['status' => 'open', 'total_minor' => 0];

    protected $fillable = [
        'tenant_id', 'reference', 'name', 'dining_table_id', 'status',
        'total_minor', 'notes', 'opened_at', 'settled_at',
    ];

    protected $casts = [
        'total_minor' => 'integer',
        'opened_at' => 'datetime',
        'settled_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(BarTabItem::class);
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }
}
