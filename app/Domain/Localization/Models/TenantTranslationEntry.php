<?php

declare(strict_types=1);

namespace App\Domain\Localization\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantTranslationEntry extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_translation_version_id', 'tenant_id', 'locale', 'key', 'value'];

    public function version(): BelongsTo
    {
        return $this->belongsTo(TenantTranslationVersion::class, 'tenant_translation_version_id');
    }
}
