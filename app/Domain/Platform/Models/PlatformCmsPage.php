<?php

declare(strict_types=1);

namespace App\Domain\Platform\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One marketing page (per locale) for the commercial site (brief §15).
 * Platform-global — not tenant-owned.
 */
class PlatformCmsPage extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    protected $attributes = ['status' => 'draft'];

    protected $fillable = [
        'slug', 'locale', 'title', 'body', 'published_body',
        'meta_description', 'status', 'sort_order', 'published_at',
    ];

    protected $casts = ['published_at' => 'datetime', 'sort_order' => 'integer'];

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    /** True when the draft body differs from what is published. */
    public function hasUnpublishedChanges(): bool
    {
        return $this->isPublished() && $this->body !== $this->published_body;
    }
}
