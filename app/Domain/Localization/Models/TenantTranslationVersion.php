<?php

declare(strict_types=1);

namespace App\Domain\Localization\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TenantTranslationVersion extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'locale', 'version', 'state', 'author_id', 'published_at'];

    protected $casts = ['published_at' => 'datetime', 'version' => 'integer'];

    public function entries(): HasMany
    {
        return $this->hasMany(TenantTranslationEntry::class);
    }

    public function isPublished(): bool
    {
        return $this->state === 'published';
    }
}
