<?php

declare(strict_types=1);

namespace App\Domain\Platform\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One entry in a platform-global reference catalogue (brief §27). Not
 * tenant-owned — these are shared reference data managed by platform staff.
 */
class MasterDataItem extends Model
{
    protected $fillable = ['catalog', 'code', 'label', 'label_am', 'sort_order', 'is_active'];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];
}
