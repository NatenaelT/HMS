<?php

declare(strict_types=1);

namespace App\Domain\Registry\Models;

use App\Domain\Commercial\Models\Feature;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A registered ERP module in the central registry (brief §8). Platform-global;
 * admin-managed. Entitlement is still carried by feature_catalog flags — a module
 * is commercially sellable only when it links to a feature AND is implemented.
 */
class ErpModule extends Model
{
    protected $table = 'erp_modules';

    protected $fillable = [
        'code', 'category', 'name_en', 'name_am', 'description', 'icon',
        'menu_position', 'version', 'availability_status', 'release_status',
        'implementation_status', 'feature_key', 'addon_price_minor', 'currency',
        'permissions', 'sort_order',
    ];

    protected $casts = [
        'permissions' => 'array',
        'menu_position' => 'integer',
        'sort_order' => 'integer',
        'addon_price_minor' => 'integer',
    ];

    public const CATEGORIES = [
        'hotel_operations' => 'Hotel Operations',
        'restaurant_operations' => 'Restaurant Operations',
        'finance_erp' => 'Finance & Enterprise Resources',
        'guest_experience' => 'Luxury Guest Experience',
        'hr_compliance' => 'Human Resources & Compliance',
        'digital_admin' => 'Digital & Enterprise Administration',
    ];

    public const RELEASE_STATUSES = [
        'planned' => 'Planned',
        'under_development' => 'Under Development',
        'testing' => 'Testing',
        'beta' => 'Beta',
        'production_ready' => 'Production Ready',
        'deprecated' => 'Deprecated',
        'disabled' => 'Disabled',
    ];

    public const IMPLEMENTATION_STATUSES = [
        'not_started' => 'Not Started',
        'in_progress' => 'In Progress',
        'implemented' => 'Implemented',
    ];

    public function dependencies(): BelongsToMany
    {
        return $this->belongsToMany(
            self::class,
            'erp_module_dependencies',
            'module_id',
            'depends_on_module_id',
        );
    }

    public function feature(): BelongsTo
    {
        return $this->belongsTo(Feature::class, 'feature_key', 'key');
    }

    /**
     * A module may be sold in a package only once it is both entitlement-backed
     * (has a feature flag) and actually implemented (brief §8 "Only expose tested
     * and implemented modules as functional or commercially available").
     */
    public function isCommerciallyAvailable(): bool
    {
        return $this->availability_status === 'available'
            && $this->feature_key !== null
            && $this->implementation_status === 'implemented';
    }

    protected function categoryLabel(): Attribute
    {
        return Attribute::get(fn () => self::CATEGORIES[$this->category] ?? $this->category);
    }

    protected function releaseLabel(): Attribute
    {
        return Attribute::get(fn () => self::RELEASE_STATUSES[$this->release_status] ?? $this->release_status);
    }
}
