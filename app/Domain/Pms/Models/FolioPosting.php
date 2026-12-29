<?php

declare(strict_types=1);

namespace App\Domain\Pms\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class FolioPosting extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'folio_id', 'type', 'description', 'amount_minor',
        'business_date', 'source_key', 'posted_at',
    ];

    protected $casts = [
        'amount_minor' => 'integer',
        'business_date' => 'date',
        'posted_at' => 'datetime',
    ];
}
