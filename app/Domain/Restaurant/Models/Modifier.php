<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Modifier extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'modifier_group_id', 'name', 'name_am', 'price_delta_minor', 'sort'];

    protected $casts = ['price_delta_minor' => 'integer', 'sort' => 'integer'];

    public function group(): BelongsTo
    {
        return $this->belongsTo(ModifierGroup::class, 'modifier_group_id');
    }
}
