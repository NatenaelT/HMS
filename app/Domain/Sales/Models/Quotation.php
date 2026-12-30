<?php

declare(strict_types=1);

namespace App\Domain\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An enterprise sales quotation (spec §28). */
class Quotation extends Model
{
    protected $table = 'sales_quotations';

    protected $fillable = [
        'opportunity_id', 'reference', 'status', 'line_items',
        'subtotal_minor', 'discount_minor', 'total_minor', 'currency',
        'valid_until', 'notes', 'sent_at', 'decided_at',
    ];

    protected $casts = [
        'line_items' => 'array',
        'subtotal_minor' => 'integer',
        'discount_minor' => 'integer',
        'total_minor' => 'integer',
        'valid_until' => 'date',
        'sent_at' => 'datetime',
        'decided_at' => 'datetime',
    ];

    public const STATUSES = ['draft', 'sent', 'accepted', 'rejected', 'expired'];

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }
}
