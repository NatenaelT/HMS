<?php

declare(strict_types=1);

namespace App\Domain\Commercial\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    protected $fillable = ['key', 'name', 'description', 'target_business_types', 'is_active', 'sort_order'];

    protected $casts = [
        'is_active' => 'boolean',
        'target_business_types' => 'array',
        'sort_order' => 'integer',
    ];

    public function versions(): HasMany
    {
        return $this->hasMany(PlanVersion::class);
    }

    public function publishedVersions(): HasMany
    {
        return $this->versions()->where('state', 'published');
    }

    /** The newest version in any state (draft included) — the one the builder edits. */
    public function latestVersion(): ?PlanVersion
    {
        return $this->versions()->orderByDesc('version')->first();
    }

    /** The current sellable version: newest published (contract-stable for subscribers). */
    public function currentPublishedVersion(): ?PlanVersion
    {
        return $this->publishedVersions()->orderByDesc('version')->first();
    }
}
