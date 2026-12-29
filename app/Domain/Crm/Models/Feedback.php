<?php

declare(strict_types=1);

namespace App\Domain\Crm\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Feedback extends Model
{
    use BelongsToTenant;

    protected $table = 'feedback';

    protected $attributes = ['kind' => 'review', 'status' => 'open'];

    protected $fillable = [
        'tenant_id', 'customer_id', 'kind', 'rating', 'subject', 'body',
        'status', 'owner_id', 'resolution',
    ];

    protected $casts = ['rating' => 'integer'];
}
