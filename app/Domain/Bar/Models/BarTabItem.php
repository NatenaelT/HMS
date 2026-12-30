<?php

declare(strict_types=1);

namespace App\Domain\Bar\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A single beverage line on a bar tab; price snapshotted on the line. */
class BarTabItem extends Model
{
    use BelongsToTenant;

    protected $attributes = ['quantity' => 1, 'unit_price_minor' => 0, 'line_total_minor' => 0];

    protected $fillable = [
        'tenant_id', 'bar_tab_id', 'menu_item_id', 'description',
        'quantity', 'unit_price_minor', 'line_total_minor',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'unit_price_minor' => 'integer',
        'line_total_minor' => 'integer',
    ];

    public function tab(): BelongsTo
    {
        return $this->belongsTo(BarTab::class, 'bar_tab_id');
    }
}
