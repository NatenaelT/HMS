<?php

declare(strict_types=1);

namespace App\Domain\Tax\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** A configurable tax rate (VAT, TOT, withholding, excise) in basis points. */
class TaxRate extends Model
{
    use BelongsToTenant;

    public const KINDS = ['vat', 'tot', 'withholding', 'excise'];

    protected $attributes = ['kind' => 'vat', 'active' => true];

    protected $fillable = ['tenant_id', 'code', 'name', 'kind', 'rate_bps', 'active'];

    protected $casts = ['rate_bps' => 'integer', 'active' => 'boolean'];

    /** Tax on a base amount at this rate (integer minor units, floored). */
    public function taxOnMinor(int $baseMinor): int
    {
        return intdiv($baseMinor * $this->rate_bps, 10000);
    }
}
