<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Access\Audit;
use App\Domain\Tenancy\Models\Building;
use App\Domain\Tenancy\Models\Department;
use App\Domain\Tenancy\Models\Floor;
use App\Domain\Tenancy\Models\Outlet;
use App\Domain\Tenancy\Models\Property;
use App\Domain\Tenancy\Models\Station;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Tenant business-configuration structure CRUD (brief §18, §26): properties and
 * their buildings/floors, outlets and their stations, and departments. Every
 * operation runs inside the acting tenant's context so the tenant scope stamps
 * tenant_id and composite FKs keep a child from ever pointing at another
 * tenant's parent. All mutations are audited.
 *
 * @phpstan-type EntitySpec array{model: class-string<Model>, fields: list<string>, parent?: array{field: string, model: class-string<Model>}}
 */
class BusinessConfigService
{
    /** @var array<string, array<string,mixed>> */
    public const ENTITIES = [
        'property' => [
            'model' => Property::class,
            'fields' => ['name', 'timezone', 'status'],
        ],
        'building' => [
            'model' => Building::class,
            'fields' => ['property_id', 'name', 'code', 'status', 'sort_order'],
            'parent' => ['field' => 'property_id', 'model' => Property::class],
        ],
        'floor' => [
            'model' => Floor::class,
            'fields' => ['building_id', 'name', 'code', 'level', 'status', 'sort_order'],
            'parent' => ['field' => 'building_id', 'model' => Building::class],
        ],
        'outlet' => [
            'model' => Outlet::class,
            'fields' => ['property_id', 'name', 'type', 'status'],
            'parent' => ['field' => 'property_id', 'model' => Property::class, 'optional' => true],
        ],
        'station' => [
            'model' => Station::class,
            'fields' => ['outlet_id', 'name', 'type', 'status'],
            'parent' => ['field' => 'outlet_id', 'model' => Outlet::class],
        ],
        'department' => [
            'model' => Department::class,
            'fields' => ['name', 'code', 'status'],
        ],
    ];

    public function __construct(private readonly TenantContext $context) {}

    /** The full structure tree for the console view. */
    public function tree(Tenant $tenant): array
    {
        return $this->context->withTenant($tenant, fn () => [
            'properties' => Property::query()->with(['buildings.floors', 'outlets.stations'])->orderBy('name')->get(),
            'departments' => Department::query()->orderBy('name')->get(),
            'orphan_outlets' => Outlet::query()->whereNull('property_id')->with('stations')->orderBy('name')->get(),
        ]);
    }

    public function create(Tenant $tenant, string $type, array $input): Model
    {
        $spec = $this->spec($type);

        return $this->context->withTenant($tenant, function () use ($tenant, $type, $spec, $input) {
            $data = $this->filter($spec, $input);
            $this->assertParent($spec, $data);

            /** @var Model $model */
            $model = $spec['model']::create($data);
            Audit::record("config.{$type}.created", $tenant->id, $type, (string) $model->getKey(), null, $data);

            return $model;
        });
    }

    public function update(Tenant $tenant, string $type, int $id, array $input): Model
    {
        $spec = $this->spec($type);

        return $this->context->withTenant($tenant, function () use ($tenant, $type, $spec, $id, $input) {
            /** @var Model $model */
            $model = $spec['model']::query()->findOrFail($id);
            $data = $this->filter($spec, $input);
            $this->assertParent($spec, $data);

            $model->fill($data)->save();
            Audit::record("config.{$type}.updated", $tenant->id, $type, (string) $id, null, $data);

            return $model;
        });
    }

    public function delete(Tenant $tenant, string $type, int $id): void
    {
        $spec = $this->spec($type);

        $this->context->withTenant($tenant, function () use ($tenant, $type, $spec, $id) {
            $model = $spec['model']::query()->findOrFail($id);
            $model->delete();
            Audit::record("config.{$type}.deleted", $tenant->id, $type, (string) $id);
        });
    }

    /** @return array<string,mixed> */
    private function spec(string $type): array
    {
        if (! isset(self::ENTITIES[$type])) {
            throw new InvalidArgumentException("Unknown structure entity: {$type}");
        }

        return self::ENTITIES[$type];
    }

    /** @return array<string,mixed> */
    private function filter(array $spec, array $input): array
    {
        return array_intersect_key($input, array_flip($spec['fields']));
    }

    /**
     * Defense-in-depth: confirm the parent exists inside the active tenant before
     * writing, so a forged parent id gets a clean 404 rather than a DB FK error.
     */
    private function assertParent(array $spec, array $data): void
    {
        if (! isset($spec['parent'])) {
            return;
        }

        $field = $spec['parent']['field'];
        $value = $data[$field] ?? null;

        if ($value === null) {
            if (! empty($spec['parent']['optional'])) {
                return;
            }
            throw new InvalidArgumentException("Missing parent {$field}.");
        }

        $spec['parent']['model']::query()->findOrFail($value);
    }
}
