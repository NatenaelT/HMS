<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Access\Models\Role;
use App\Domain\Tenancy\Models\Department;
use App\Domain\Tenancy\Models\Membership;
use App\Domain\Tenancy\Models\Outlet;
use App\Domain\Tenancy\Models\Property;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Models\TenantOnboarding;
use App\Support\Tenancy\TenantContext;

/**
 * Tenant onboarding progress (brief §16). Guides the owner through first-run
 * setup. Most steps are detected from real data (a step is "done" the moment the
 * underlying records exist); the few with no data signal are acknowledged
 * manually and persisted on the onboarding record, so progress can be saved and
 * finished later.
 */
class OnboardingService
{
    /**
     * Ordered step definitions. Each: key, title, hint, route, and either an
     * auto-detect signal (closure returning bool) or manual acknowledgement.
     *
     * @var array<int, array{key:string,title:string,hint:string,route:string,auto:bool}>
     */
    public const STEPS = [
        ['key' => 'profile', 'title' => 'Complete your business profile', 'hint' => 'Name, legal name, currency and timezone.', 'route' => 'business-profile.edit', 'auto' => true],
        ['key' => 'language', 'title' => 'Choose your languages', 'hint' => 'Default and enabled languages (English / Amharic).', 'route' => 'business-profile.edit', 'auto' => true],
        ['key' => 'branding', 'title' => 'Set up your branding', 'hint' => 'Logo and brand colours.', 'route' => 'branding.index', 'auto' => true],
        ['key' => 'properties', 'title' => 'Register your properties', 'hint' => 'Hotels, branches and their buildings and floors.', 'route' => 'structure.index', 'auto' => true],
        ['key' => 'structure', 'title' => 'Add outlets and departments', 'hint' => 'Restaurants, outlets, service stations and departments.', 'route' => 'structure.index', 'auto' => true],
        ['key' => 'employees', 'title' => 'Invite your team', 'hint' => 'Register staff beyond yourself.', 'route' => 'staff.index', 'auto' => true],
        ['key' => 'roles', 'title' => 'Review roles & permissions', 'hint' => 'Use built-in roles or create your own.', 'route' => 'roles.index', 'auto' => false],
        ['key' => 'modules', 'title' => 'Review your modules', 'hint' => 'See what your plan unlocks.', 'route' => 'modules.index', 'auto' => false],
        ['key' => 'website', 'title' => 'Publish your website', 'hint' => 'Customise and publish your public site.', 'route' => 'cms.index', 'auto' => false],
    ];

    public function __construct(private readonly TenantContext $context) {}

    public function record(Tenant $tenant): TenantOnboarding
    {
        return $this->context->withTenant($tenant, fn () => TenantOnboarding::firstOrCreate(['tenant_id' => $tenant->id]));
    }

    /**
     * @return array{steps: array<int, array<string,mixed>>, done: int, total: int, percent: int, complete: bool}
     */
    public function progress(Tenant $tenant): array
    {
        $record = $this->record($tenant);
        $manual = (array) ($record->steps ?? []);
        $signals = $this->signals($tenant);

        $steps = [];
        $done = 0;
        foreach (self::STEPS as $def) {
            $auto = $def['auto'] && ($signals[$def['key']] ?? false);
            $acknowledged = in_array($manual[$def['key']] ?? null, ['done', 'skipped'], true);
            $isDone = $auto || $acknowledged;
            $done += $isDone ? 1 : 0;

            $steps[] = $def + [
                'done' => $isDone,
                'skipped' => ($manual[$def['key']] ?? null) === 'skipped',
                'source' => $auto ? 'auto' : ($acknowledged ? 'manual' : 'pending'),
            ];
        }

        $total = count(self::STEPS);
        $percent = $total > 0 ? (int) round($done / $total * 100) : 0;

        // Keep the completion stamp in step with reality.
        $this->context->withTenant($tenant, function () use ($record, $done, $total) {
            if ($done >= $total && $record->completed_at === null) {
                $record->update(['completed_at' => now()]);
            } elseif ($done < $total && $record->completed_at !== null) {
                $record->update(['completed_at' => null]);
            }
        });

        return ['steps' => $steps, 'done' => $done, 'total' => $total, 'percent' => $percent, 'complete' => $done >= $total];
    }

    public function markStep(Tenant $tenant, string $key, string $state): void
    {
        if (! in_array($key, array_column(self::STEPS, 'key'), true) || ! in_array($state, ['done', 'skipped', 'reset'], true)) {
            return;
        }

        $record = $this->record($tenant);
        $steps = (array) ($record->steps ?? []);
        if ($state === 'reset') {
            unset($steps[$key]);
        } else {
            $steps[$key] = $state;
        }
        $this->context->withTenant($tenant, fn () => $record->update(['steps' => $steps ?: null]));
    }

    public function dismiss(Tenant $tenant): void
    {
        $record = $this->record($tenant);
        $this->context->withTenant($tenant, fn () => $record->update(['dismissed_at' => now()]));
    }

    /** @return array<string,bool> auto-detected completion signals, keyed by step */
    private function signals(Tenant $tenant): array
    {
        return $this->context->withTenant($tenant, fn () => [
            'profile' => filled($tenant->legal_name),
            'language' => is_array($tenant->enabled_locales) && count($tenant->enabled_locales) >= 1,
            'branding' => ! empty($tenant->brand),
            'properties' => Property::query()->exists(),
            'structure' => Outlet::query()->exists() || Department::query()->exists(),
            'employees' => Membership::query()->where('tenant_id', $tenant->id)->where('status', 'active')->count() > 1,
            'roles' => Role::query()->where('tenant_id', $tenant->id)->where('is_system', false)->exists(),
        ]);
    }
}
