<?php

declare(strict_types=1);

namespace App\Domain\Deposits\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Deposit extends Model
{
    use BelongsToTenant;

    public const HOLDER_RESERVATION = 'reservation';

    public const HOLDER_EVENT = 'event_booking';

    protected $attributes = ['required_minor' => 0, 'status' => 'pending'];

    protected $fillable = ['tenant_id', 'holder_type', 'holder_id', 'required_minor', 'status'];

    protected $casts = ['required_minor' => 'integer'];

    public function transactions(): HasMany
    {
        return $this->hasMany(DepositTransaction::class);
    }
}
