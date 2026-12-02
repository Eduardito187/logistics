<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository;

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
}
