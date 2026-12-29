<?php

declare(strict_types=1);

namespace App\Domain\Pms\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Guest extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'name', 'email', 'phone', 'id_document'];
}
