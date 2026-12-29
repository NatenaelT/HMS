<?php

declare(strict_types=1);

namespace App\Domain\Pms\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Folio extends Model
{
    use BelongsToTenant;

    protected $attributes = ['status' => 'open', 'balance_minor' => 0];

    protected $fillable = ['tenant_id', 'reservation_id', 'status', 'balance_minor', 'closed_at'];

    protected $casts = ['balance_minor' => 'integer', 'closed_at' => 'datetime'];

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function postings(): HasMany
    {
        return $this->hasMany(FolioPosting::class);
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }
}
