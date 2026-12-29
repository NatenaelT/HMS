<?php

declare(strict_types=1);

namespace App\Domain\Localization\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BaseTranslationKey extends Model
{
    protected $fillable = ['key', 'module', 'is_protected'];

    protected $casts = ['is_protected' => 'boolean'];

    public function values(): HasMany
    {
        return $this->hasMany(BaseTranslationValue::class);
    }
}
