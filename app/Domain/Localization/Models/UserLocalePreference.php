<?php

declare(strict_types=1);

namespace App\Domain\Localization\Models;

use Illuminate\Database\Eloquent\Model;

class UserLocalePreference extends Model
{
    protected $fillable = ['user_id', 'tenant_id', 'locale'];
}
