<?php

declare(strict_types=1);

namespace App\Domain\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A Betanor sales lead (spec §27). Platform-global; not tenant-owned. */
class Lead extends Model
{
    protected $table = 'sales_leads';

    protected $fillable = [
        'company_name', 'contact_name', 'email', 'phone', 'industry',
        'source', 'status', 'notes', 'owner_id', 'qualified_at',
    ];

    protected $casts = ['qualified_at' => 'datetime'];

    public const STATUSES = ['new', 'contacted', 'qualified', 'disqualified', 'converted'];

    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class);
    }
}
