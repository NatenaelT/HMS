<?php

declare(strict_types=1);

namespace App\Domain\Localization\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BaseTranslationValue extends Model
{
    protected $fillable = ['base_translation_key_id', 'locale', 'value'];

    public function key(): BelongsTo
    {
        return $this->belongsTo(BaseTranslationKey::class, 'base_translation_key_id');
    }
}
