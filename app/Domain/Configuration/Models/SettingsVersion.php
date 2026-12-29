<?php

declare(strict_types=1);

namespace App\Domain\Configuration\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class SettingsVersion extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'key', 'version', 'state', 'value', 'author_id', 'reason', 'published_at'];

    protected $casts = ['value' => 'array', 'version' => 'integer', 'published_at' => 'datetime'];
}
