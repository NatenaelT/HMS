<?php

declare(strict_types=1);

namespace App\Domain\Commercial\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    protected $fillable = ['key', 'name', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function versions(): HasMany
    {
        return $this->hasMany(PlanVersion::class);
    }

    public function publishedVersions(): HasMany
    {
        return $this->versions()->where('state', 'published');
    }
}
