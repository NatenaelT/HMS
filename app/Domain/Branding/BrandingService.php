<?php

declare(strict_types=1);

namespace App\Domain\Branding;

use App\Domain\Access\Audit;
use App\Domain\Branding\Exceptions\BrandingException;
use App\Domain\Configuration\Models\SettingsVersion;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Tenant branding lifecycle on top of the versioned config engine: draft ->
 * publish, non-destructive and rollback-friendly (ADM-06 / §5 — publishing
 * config never needs a deploy). Tenant admins configure their own branding; the
 * platform admin controls which presets are available and may set an override.
 *
 * All writes are tenant-scoped through TenantContext, so a save can only ever
 * touch the acting tenant's own settings rows.
 */
final class BrandingService
{
    public const KEY = BrandingResolver::KEY;

    public function __construct(private readonly TenantContext $context) {}

    /** The current draft branding value for the tenant, if a draft exists. */
    public function draft(Tenant $tenant): ?TenantBranding
    {
        return $this->context->withTenant($tenant, function () {
            $row = SettingsVersion::query()
                ->where('key', self::KEY)->where('state', 'draft')
                ->latest('version')->first();

            return is_array($row?->value) ? TenantBranding::fromArray($row->value, 'draft') : null;
        });
    }

    /**
     * Validate tenant input and save it as a new (or updated) draft version.
     * The preset must be one the platform allows this tenant; colours must be
     * safe hex; the font must be whitelisted.
     *
     * @param  array<string, mixed>  $input
     */
    public function saveDraft(Tenant $tenant, array $input): TenantBranding
    {
        $branding = $this->validate($tenant, $input);

        $this->context->withTenant($tenant, function () use ($tenant, $branding) {
            DB::transaction(function () use ($tenant, $branding) {
                $draft = SettingsVersion::query()
                    ->where('key', self::KEY)->where('state', 'draft')
                    ->latest('version')->first();

                if ($draft !== null) {
                    $draft->update(['value' => $branding->toArray(), 'author_id' => Auth::id()]);
                } else {
                    $next = (int) SettingsVersion::query()->where('key', self::KEY)->max('version') + 1;

                    SettingsVersion::create([
                        'key' => self::KEY,
                        'version' => $next,
                        'state' => 'draft',
                        'value' => $branding->toArray(),
                        'author_id' => Auth::id(),
                        'reason' => 'branding draft',
                    ]);
                }

                Audit::record(
                    action: 'branding.draft_saved',
                    tenantId: $tenant->id,
                    resourceType: 'settings_version',
                    resourceId: self::KEY,
                    changes: $branding->toArray(),
                );
            });
        });

        return $branding;
    }

    /** Publish the tenant's current draft, superseding any live branding. */
    public function publish(Tenant $tenant): TenantBranding
    {
        return $this->context->withTenant($tenant, function () use ($tenant) {
            return DB::transaction(function () use ($tenant) {
                $draft = SettingsVersion::query()
                    ->where('key', self::KEY)->where('state', 'draft')
                    ->latest('version')->first();

                if ($draft === null) {
                    throw new BrandingException('There is no branding draft to publish.');
                }

                SettingsVersion::query()
                    ->where('key', self::KEY)->where('state', 'published')
                    ->update(['state' => 'superseded']);

                $draft->update(['state' => 'published', 'published_at' => now()]);

                Audit::record(
                    action: 'branding.published',
                    tenantId: $tenant->id,
                    resourceType: 'settings_version',
                    resourceId: (string) $draft->id,
                    changes: ['version' => $draft->version],
                );

                return TenantBranding::fromArray($draft->value, 'published');
            });
        });
    }

    /**
     * Platform-side policy: which presets the tenant may use and an optional
     * override. Writes the control-plane column on the tenant row directly.
     *
     * @param  array<int, string>|null  $allowedPresets
     * @param  array<string, mixed>|null  $override
     */
    public function setPolicy(Tenant $tenant, ?array $allowedPresets, ?array $override): void
    {
        $presets = null;

        if (is_array($allowedPresets)) {
            $presets = array_values(array_intersect($allowedPresets, ThemePresets::keys()));

            if ($presets === []) {
                throw new BrandingException('At least one preset theme must remain available to the tenant.');
            }
        }

        $cleanOverride = null;

        if (is_array($override) && $override !== []) {
            // An override must itself be a valid, allowed branding value.
            $tenant->branding_policy = array_merge($tenant->branding_policy ?? [], ['allowed_presets' => $presets]);
            $cleanOverride = $this->validate($tenant, $override)->toArray();
        }

        $tenant->branding_policy = [
            'allowed_presets' => $presets,
            'override' => $cleanOverride,
        ];
        $tenant->save();

        Audit::record(
            action: 'branding.policy_set',
            tenantId: $tenant->id,
            resourceType: 'tenant',
            resourceId: (string) $tenant->id,
            changes: ['allowed_presets' => $presets, 'override' => $cleanOverride !== null],
        );
    }

    /**
     * Validate loosely-typed branding input against this tenant's policy.
     *
     * @param  array<string, mixed>  $input
     */
    private function validate(Tenant $tenant, array $input): TenantBranding
    {
        $preset = (string) ($input['preset'] ?? ThemePresets::DEFAULT);

        if (! ThemePresets::has($preset)) {
            throw new BrandingException("Unknown theme preset: {$preset}");
        }

        if (! in_array($preset, $tenant->allowedThemes(), true)) {
            throw new BrandingException("The theme \"{$preset}\" is not available to this tenant.");
        }

        if (isset($input['primary']) && $input['primary'] !== '' && TenantBranding::safeColor($input['primary']) === null) {
            throw new BrandingException('The primary colour must be a hex value like #15315e.');
        }

        if (isset($input['accent']) && $input['accent'] !== '' && TenantBranding::safeColor($input['accent']) === null) {
            throw new BrandingException('The accent colour must be a hex value like #e0a63c.');
        }

        if (isset($input['font']) && $input['font'] !== '' && ! in_array($input['font'], ThemePresets::fontKeys(), true)) {
            throw new BrandingException('That font choice is not available.');
        }

        return TenantBranding::fromArray($input, 'draft');
    }
}
