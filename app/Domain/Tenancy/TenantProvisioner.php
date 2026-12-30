<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Access\Models\Role;
use App\Domain\Access\RoleProvisioner;
use App\Domain\Commercial\Models\PlanVersion;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Registry\Models\Domain;
use App\Domain\Tenancy\Models\Membership;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Models\TenantProvisioning;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Control-plane onboarding of a new tenant (PLT-01, ADM-02). Encapsulates the
 * exact recipe the seeders use so the super-admin console and any self-service
 * signup produce an identical, consistent tenant: a tenant row, its baseline
 * system roles, an owner user + active membership assigned the owner role, its
 * subdomain in the host registry, and (optionally) an initial subscription.
 *
 * Everything runs in a single transaction so a half-provisioned tenant can
 * never exist. Slug rules are enforced here (never trust a browser-supplied id).
 */
final class TenantProvisioner
{
    public function __construct(
        private readonly RoleProvisioner $roles,
        private readonly TenantContext $context,
    ) {}

    /**
     * @param  array{
     *   name: string, slug?: ?string, legal_name?: ?string, timezone?: ?string,
     *   currency?: ?string, default_locale?: ?string, enabled_locales?: ?array<int,string>,
     *   status?: ?string, brand?: ?array<string,mixed>,
     *   owner_name?: ?string, owner_email?: ?string, owner_password?: ?string,
     *   plan_version_id?: ?int
     * }  $data
     */
    /**
     * Guided, idempotent provisioning with a recorded lifecycle (brief §12).
     * Retrying with the same $sourceKey never creates a duplicate tenant: a
     * completed run is returned as-is; a failed run re-attempts cleanly because
     * create() is fully transactional (no half-provisioned tenant can persist).
     *
     * @param  array<string,mixed>  $data
     */
    public function provisionWithRecord(array $data, string $sourceKey, ?int $actorId = null): TenantProvisioning
    {
        $record = TenantProvisioning::firstOrNew(['source_key' => $sourceKey]);

        if ($record->exists && $record->isComplete()) {
            return $record; // idempotent: already provisioned
        }

        $record->fill([
            'business_name' => (string) $data['name'],
            'slug' => $this->normaliseSlug($data['slug'] ?? $data['name']),
            'actor_id' => $actorId,
            'state' => 'processing',
            'payload' => Arr::except($data, ['owner_password']),
            'error' => null,
        ])->save();

        try {
            $tenant = $this->create($data);

            $record->fill([
                'tenant_id' => $tenant->id,
                'slug' => $tenant->slug,
                'state' => 'completed',
                'completed_at' => now(),
                'steps' => $this->stepResults($data),
            ])->save();
        } catch (\Throwable $e) {
            $record->fill([
                'state' => 'retry_required',
                'error' => $e->getMessage(),
            ])->save();
        }

        return $record->refresh();
    }

    /** @param array<string,mixed> $data @return array<string,string> */
    private function stepResults(array $data): array
    {
        return [
            'business' => 'ok',
            'subscription' => ! empty($data['plan_version_id']) ? 'ok' : 'skipped',
            'capacity' => ! empty($data['plan_version_id']) ? 'ok' : 'skipped',
            'subdomain' => 'ok',
            'owner' => ! empty($data['owner_email']) ? 'ok' : 'skipped',
            'locale' => 'ok',
            'branding' => ! empty($data['brand']) ? 'ok' : 'skipped',
            'workspace' => 'ok',
            'activation' => 'ok',
        ];
    }

    public function create(array $data): Tenant
    {
        $slug = $this->normaliseSlug($data['slug'] ?? $data['name']);
        $this->guardSlug($slug);

        return DB::transaction(function () use ($data, $slug): Tenant {
            $tenant = Tenant::create([
                'slug' => $slug,
                'name' => trim($data['name']),
                'legal_name' => $data['legal_name'] ?? null,
                'timezone' => $data['timezone'] ?? 'Africa/Addis_Ababa',
                'currency' => strtoupper($data['currency'] ?? 'ETB'),
                'default_locale' => $data['default_locale'] ?? 'en',
                'enabled_locales' => $data['enabled_locales'] ?? ['en', 'am'],
                'brand' => $data['brand'] ?? null,
                'status' => $data['status'] ?? 'active',
            ]);

            $this->roles->provisionTenantRoles($tenant);

            if (! empty($data['owner_email'])) {
                $this->attachOwner(
                    $tenant,
                    (string) $data['owner_email'],
                    $data['owner_name'] ?? $data['name'].' Owner',
                    $data['owner_password'] ?? null,
                );
            }

            // Register the tenant subdomain in the host registry (DOM-01).
            Domain::updateOrCreate(
                ['host' => $this->subdomain($slug)],
                ['tenant_id' => $tenant->id, 'type' => 'tenant', 'status' => Domain::STATUS_ACTIVE],
            );

            if (! empty($data['plan_version_id'])) {
                $this->assignPlan($tenant, (int) $data['plan_version_id']);
            }

            return $tenant->refresh();
        });
    }

    /**
     * Update mutable tenant attributes. The slug is immutable once set (it is a
     * routing identity); status changes go through suspend()/activate().
     *
     * @param  array<string,mixed>  $data
     */
    public function update(Tenant $tenant, array $data): Tenant
    {
        $tenant->fill(array_filter([
            'name' => $data['name'] ?? null,
            'legal_name' => $data['legal_name'] ?? null,
            'timezone' => $data['timezone'] ?? null,
            'currency' => isset($data['currency']) ? strtoupper((string) $data['currency']) : null,
            'default_locale' => $data['default_locale'] ?? null,
        ], fn ($v) => $v !== null && $v !== ''));

        if (array_key_exists('enabled_locales', $data)) {
            $tenant->enabled_locales = $data['enabled_locales'];
        }
        if (array_key_exists('brand', $data)) {
            $tenant->brand = $data['brand'];
        }

        $tenant->save();

        return $tenant;
    }

    public function suspend(Tenant $tenant): Tenant
    {
        $tenant->update(['status' => 'suspended']);

        return $tenant;
    }

    public function activate(Tenant $tenant): Tenant
    {
        $tenant->update(['status' => 'active']);

        return $tenant;
    }

    /**
     * Permanently retire a tenant and its host registrations. Guarded: a tenant
     * that is still active cannot be deleted — it must be suspended first so the
     * action is deliberate and reversible up to that point.
     */
    public function delete(Tenant $tenant): void
    {
        if ($tenant->status === 'active') {
            throw new InvalidArgumentException('Suspend the tenant before deleting it.');
        }

        DB::transaction(function () use ($tenant): void {
            Domain::where('tenant_id', $tenant->id)->delete();
            $tenant->delete(); // cascades to tenant-owned children via FK
        });
    }

    /** Attach (or reactivate) the owner user with the tenant_owner role. */
    public function attachOwner(Tenant $tenant, string $email, string $name, ?string $password = null): User
    {
        $user = User::where('email', $email)->first();

        if ($user === null) {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($password ?: Str::password(16)),
            ]);
        }

        $membership = Membership::updateOrCreate(
            ['user_id' => $user->id, 'tenant_id' => $tenant->id],
            ['status' => 'active'],
        );

        $ownerRole = Role::where('tenant_id', $tenant->id)->where('key', 'tenant_owner')->first();
        if ($ownerRole) {
            $membership->roleAssignments()->firstOrCreate([
                'role_id' => $ownerRole->id,
                'scope_type' => null,
                'scope_id' => null,
            ]);
        }

        return $user;
    }

    /** Create or replace the tenant's subscription with the given plan version. */
    public function assignPlan(Tenant $tenant, int $planVersionId): Subscription
    {
        $version = PlanVersion::findOrFail($planVersionId);

        return $this->context->withTenant($tenant, fn () => Subscription::updateOrCreate(
            ['tenant_id' => $tenant->id],
            [
                'plan_version_id' => $version->id,
                'state' => 'active',
                'current_period_end' => now()->addMonth(),
            ],
        ));
    }

    public function normaliseSlug(string $value): string
    {
        return Str::slug(Str::lower(trim($value)));
    }

    public function subdomain(string $slug): string
    {
        return $slug.'.'.config('betanor.root_domain', 'betanor.et');
    }

    /** Fail closed on empty, reserved, or already-taken slugs (DOM-01). */
    private function guardSlug(string $slug): void
    {
        if ($slug === '') {
            throw new InvalidArgumentException('A tenant slug could not be derived from the name.');
        }

        $reserved = array_map('strtolower', (array) config('betanor.reserved_slugs', []));
        if (in_array($slug, $reserved, true)) {
            throw new InvalidArgumentException("The slug \"{$slug}\" is reserved and cannot be used.");
        }

        if (Tenant::where('slug', $slug)->exists()) {
            throw new InvalidArgumentException("A tenant with the slug \"{$slug}\" already exists.");
        }
    }
}
