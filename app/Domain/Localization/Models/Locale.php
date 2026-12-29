<?php

declare(strict_types=1);

namespace App\Domain\Localization\Models;

use Illuminate\Database\Eloquent\Model;

class Locale extends Model
{
    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['code', 'name', 'native_name', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
