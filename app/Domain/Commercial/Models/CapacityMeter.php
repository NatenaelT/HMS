<?php

declare(strict_types=1);

namespace App\Domain\Commercial\Models;

use Illuminate\Database\Eloquent\Model;

class CapacityMeter extends Model
{
    protected $fillable = ['key', 'name', 'unit'];
}
