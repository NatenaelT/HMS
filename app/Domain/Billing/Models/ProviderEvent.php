<?php

declare(strict_types=1);

namespace App\Domain\Billing\Models;

use Illuminate\Database\Eloquent\Model;

class ProviderEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'provider', 'event_id', 'tx_ref', 'signature_valid',
        'processed', 'payload', 'received_at', 'processed_at',
    ];

    protected $casts = [
        'signature_valid' => 'boolean',
        'processed' => 'boolean',
        'payload' => 'array',
        'received_at' => 'datetime',
        'processed_at' => 'datetime',
    ];
}
