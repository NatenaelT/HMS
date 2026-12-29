<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Models;

use App\Domain\Branding\ThemePresets;
use App\Domain\Commercial\Models\Subscription;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tenant extends Model
{
    use HasFactory;

    protected $fillable = [
        'slug', 'name', 'legal_name', 'timezone', 'currency',
        'default_locale', 'enabled_locales', 'brand', 'branding_policy', 'status',
    ];

    protected $casts = [
        'enabled_locales' => 'array',
        'brand' => 'array',
        'branding_policy' => 'array',
    ];

    /**
     * Preset theme keys this tenant is allowed to choose, as set by the platform
     * admin. Null/empty means "all presets". Always intersected with the
     * code-defined catalogue so a stale value can never widen the choice.
     *
     * @return array<int, string>
     */
    public function allowedThemes(): array
    {
        $allowed = $this->branding_policy['allowed_presets'] ?? null;

        if (! is_array($allowed) || $allowed === []) {
            return ThemePresets::keys();
        }

        return array_values(array_intersect($allowed, ThemePresets::keys()));
    }

    /** A platform-set branding override that wins over the tenant's own, if any. */
    public function brandingOverride(): ?array
    {
        $override = $this->branding_policy['override'] ?? null;

        return is_array($override) && $override !== [] ? $override : null;
    }

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
    }

    public function outlets(): HasMany
    {
        return $this->hasMany(Outlet::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function subscription(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
