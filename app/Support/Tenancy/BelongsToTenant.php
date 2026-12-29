<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use RuntimeException;

/**
 * Applies tenant scoping to a model as defense-in-depth. This is NOT the sole
 * security boundary — composite tenant-aware FKs, policies and a least-privilege
 * DB role enforce isolation too (SRS §7 explicitly warns MySQL has no RLS and a
 * global scope alone is insufficient).
 *
 * Behaviour:
 *  - A tenant is active  -> all queries are filtered to that tenant, and new
 *    rows are stamped with it. Writing a row for another tenant throws.
 *  - Platform mode        -> queries span tenants (control plane only).
 *  - Neither              -> FAIL CLOSED: querying/creating throws, so a missing
 *    tenant context can never silently expose or mix tenants.
 *
 * Escape hatches are explicit and greppable: ::acrossTenants() and
 * ->newQueryWithoutTenantScope().
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            /** @var TenantContext $context */
            $context = app(TenantContext::class);

            if ($context->hasTenant()) {
                $tenantId = $context->id();

                if ($model->getAttribute('tenant_id') === null) {
                    $model->setAttribute('tenant_id', $tenantId);
                } elseif ((int) $model->getAttribute('tenant_id') !== $tenantId) {
                    throw new RuntimeException(
                        'Refusing to write a row for a different tenant than the active context.'
                    );
                }

                return;
            }

            if ($context->isPlatformMode()) {
                if ($model->getAttribute('tenant_id') === null) {
                    throw new RuntimeException(
                        'Platform mode must set tenant_id explicitly when creating tenant-owned rows.'
                    );
                }

                return;
            }

            throw new RuntimeException(
                'Cannot create a tenant-owned '.static::class.' without an active tenant context.'
            );
        });
    }

    /** Explicit, auditable cross-tenant query (platform/control-plane use). */
    public static function acrossTenants(): Builder
    {
        return static::query()->withoutGlobalScope(TenantScope::class);
    }
}

/**
 * The global scope. Kept in the same file for locality.
 */
final class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        /** @var TenantContext $context */
        $context = app(TenantContext::class);

        if ($context->hasTenant()) {
            $builder->where($model->getTable().'.tenant_id', $context->id());

            return;
        }

        if ($context->isPlatformMode()) {
            return; // control plane spans tenants
        }

        // Fail closed: no context => refuse to run a tenant query.
        throw new RuntimeException(
            'Query on tenant-owned '.$model::class.' attempted with no active tenant context.'
        );
    }
}
