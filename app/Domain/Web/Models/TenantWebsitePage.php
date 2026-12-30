<?php

declare(strict_types=1);

namespace App\Domain\Web\Models;

use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A section-based public website page for one tenant (brief §23). Tenant-owned.
 * `sections` is the working copy; `published_sections` is what visitors see.
 */
class TenantWebsitePage extends Model
{
    use BelongsToTenant;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    protected $attributes = ['status' => 'draft'];

    protected $fillable = [
        'tenant_id', 'slug', 'locale', 'page_type', 'title',
        'sections', 'published_sections', 'meta_description',
        'status', 'sort_order', 'published_at', 'archived_at',
    ];

    protected $casts = [
        'sections' => 'array',
        'published_sections' => 'array',
        'sort_order' => 'integer',
        'published_at' => 'datetime',
        'archived_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED && $this->archived_at === null;
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }
}
