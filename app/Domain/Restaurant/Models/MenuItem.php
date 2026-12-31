<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Models;

use App\Domain\Tenancy\Models\Station;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MenuItem extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'menu_category_id', 'station_id', 'name', 'name_am', 'code', 'sku',
        'description', 'description_am', 'unit', 'photo_path',
        'base_price_minor', 'prep_cost_minor', 'promo_price_minor', 'prep_minutes',
        'tax_class', 'service_charge_eligible', 'is_available', 'is_sold_out',
        'delivery_eligible', 'takeaway_eligible', 'room_service_eligible',
        'dietary', 'allergens',
    ];

    protected $attributes = ['is_available' => true, 'tax_class' => 'standard'];

    protected $casts = [
        'base_price_minor' => 'integer',
        'prep_cost_minor' => 'integer',
        'promo_price_minor' => 'integer',
        'prep_minutes' => 'integer',
        'is_available' => 'boolean',
        'is_sold_out' => 'boolean',
        'service_charge_eligible' => 'boolean',
        'delivery_eligible' => 'boolean',
        'takeaway_eligible' => 'boolean',
        'room_service_eligible' => 'boolean',
        'dietary' => 'array',
        'allergens' => 'array',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(MenuCategory::class, 'menu_category_id');
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class, 'station_id');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(MenuItemVariant::class);
    }

    public function modifierGroups(): BelongsToMany
    {
        return $this->belongsToMany(ModifierGroup::class, 'menu_item_modifier_group')
            ->withPivot('sort')->withTimestamps()->orderBy('menu_item_modifier_group.sort');
    }

    /** The price a guest is charged now: an active promo price, else the base price. */
    public function sellingPriceMinor(): int
    {
        $promo = $this->promo_price_minor;
        if ($promo !== null && $promo >= 0 && $promo < (int) $this->base_price_minor) {
            return (int) $promo;
        }

        return (int) $this->base_price_minor;
    }

    /** A sellable item is available and not sold out. */
    public function isSellable(): bool
    {
        return $this->is_available && ! $this->is_sold_out;
    }
}
