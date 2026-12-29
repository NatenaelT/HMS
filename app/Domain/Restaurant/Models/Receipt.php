<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Receipt extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'order_id', 'number', 'payload', 'copy_of'];

    protected $casts = ['payload' => 'array'];

    public function isCopy(): bool
    {
        return $this->copy_of !== null;
    }
}
