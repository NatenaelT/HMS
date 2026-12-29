<?php

declare(strict_types=1);

namespace App\Domain\Web\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class CmsPage extends Model
{
    use BelongsToTenant;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    protected $attributes = ['status' => 'draft'];

    protected $fillable = ['tenant_id', 'slug', 'locale', 'title', 'body', 'status', 'published_at'];

    protected $casts = ['published_at' => 'datetime'];

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }
}
