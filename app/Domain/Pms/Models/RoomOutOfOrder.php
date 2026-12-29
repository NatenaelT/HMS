<?php

declare(strict_types=1);

namespace App\Domain\Pms\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class RoomOutOfOrder extends Model
{
    use BelongsToTenant;

    protected $table = 'room_out_of_order';

    protected $fillable = ['tenant_id', 'room_id', 'start_date', 'end_date', 'reason'];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date'];
}
