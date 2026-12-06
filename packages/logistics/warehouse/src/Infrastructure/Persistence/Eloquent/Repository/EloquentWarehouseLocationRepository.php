<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository;

use Illuminate\Support\Facades\DB;
use Logistics\Warehouse\Domain\Contract\WarehouseLocationRepository;
use Logistics\Warehouse\Domain\Model\WarehouseLocation;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Mapper\WarehouseLocationMapper;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLocationRecord;

/**
 * Implementación Eloquent del repositorio del maestro de ubicaciones (lado de escritura). `save` es un
 * upsert por id.
 */
final readonly class EloquentWarehouseLocationRepository implements WarehouseLocationRepository
{
    public function __construct(
        private WarehouseLocationMapper $mapper = new WarehouseLocationMapper,
    ) {}

    public function nextIdentity(): WarehouseLocationId
    {
        return WarehouseLocationId::generate();
    }

    public function save(WarehouseLocation $location): void
    {
        $row = $this->mapper->toRow($location);
        WarehouseLocationRecord::query()->updateOrCreate(['id' => $row['id']], $row);
    }

    public function findById(WarehouseLocationId $id): ?WarehouseLocation
    {
        $record = WarehouseLocationRecord::query()->find($id->toString());

        return $record instanceof WarehouseLocationRecord ? $this->mapper->toDomain($record) : null;
    }

    public function codeExists(string $nodeId, string $code): bool
    {
        return WarehouseLocationRecord::query()
            ->where('node_id', $nodeId)
            ->where('code', strtoupper(trim($code)))
            ->exists();
    }

    public function unplacedBinIds(string $nodeId): array
    {
        // array_values garantiza una lista (claves 0..n) para el tipo de retorno list<string>.
        return array_values(
            WarehouseLocationRecord::query()
                ->where('node_id', $nodeId)
                ->where('active', true)
                ->whereNull('pos_x')
                ->orderBy('code')
                ->pluck('id')
                ->map(static fn (mixed $id): string => (string) $id)
                ->all(),
        );
    }

    public function saveGeometries(array $placements): void
    {
        if ($placements === []) {
            return;
        }

        // Una ÚNICA sentencia UPDATE ... FROM (VALUES ...): actualiza TODOS los bins en un solo viaje a la
        // base (sin N+1 ni un UPDATE por bin). Postgres infiere mal los tipos de una lista VALUES con
        // placeholders, así que cada columna se castea explícitamente; `updated_at = now()` evita un
        // binding extra. Se envuelve en transacción para que la grilla se aplique de forma atómica.
        $tuples = [];
        $bindings = [];
        foreach ($placements as $placement) {
            $geometry = $placement->geometry;
            $tuples[] = '(?, ?, ?, ?, ?, ?, ?, ?, ?)';
            $bindings[] = $placement->locationId;
            $bindings[] = $geometry->x;
            $bindings[] = $geometry->y;
            $bindings[] = $geometry->z;
            $bindings[] = $geometry->w;
            $bindings[] = $geometry->d;
            $bindings[] = $geometry->h;
            $bindings[] = $geometry->maxWeightKg;
            $bindings[] = $geometry->maxVolumeM3;
        }

        $values = implode(', ', $tuples);
        $sql = <<<SQL
            update warehouse_locations as t set
                pos_x = v.pos_x::numeric,
                pos_y = v.pos_y::numeric,
                pos_z = v.pos_z::numeric,
                dim_w = v.dim_w::numeric,
                dim_d = v.dim_d::numeric,
                dim_h = v.dim_h::numeric,
                max_weight_kg = v.max_weight_kg::numeric,
                max_volume_m3 = v.max_volume_m3::numeric,
                updated_at = now()
            from (values {$values}) as v(id, pos_x, pos_y, pos_z, dim_w, dim_d, dim_h, max_weight_kg, max_volume_m3)
            where t.id = v.id::uuid
            SQL;

        DB::transaction(static function () use ($sql, $bindings): void {
            DB::update($sql, $bindings);
        });
    }
}
