<?php

declare(strict_types=1);

namespace App\Domain\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An enterprise sales contract (spec §28). */
class Contract extends Model
{
    protected $table = 'sales_contracts';

    protected $fillable = [
        'opportunity_id', 'quotation_id', 'reference', 'status',
        'value_minor', 'currency', 'term_start', 'term_end',
        'attachment_path', 'terms', 'signed_at',
    ];

    protected $casts = [
        'value_minor' => 'integer',
        'term_start' => 'date',
        'term_end' => 'date',
        'signed_at' => 'datetime',
    ];

    public const STATUSES = ['draft', 'sent', 'signed', 'active', 'terminated'];

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }
}
