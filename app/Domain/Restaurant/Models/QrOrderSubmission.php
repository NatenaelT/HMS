<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * Records an accepted QR guest-order submission key so a retried / double-tapped
 * submission is idempotent and never duplicates items (spec §31).
 */
class QrOrderSubmission extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'order_id', 'submission_key'];
}
