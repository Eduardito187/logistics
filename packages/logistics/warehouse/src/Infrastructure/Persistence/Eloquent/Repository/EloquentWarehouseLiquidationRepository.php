<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository;

use Logistics\Warehouse\Domain\Contract\WarehouseLiquidationRepository;
use Logistics\Warehouse\Domain\Model\WarehouseLiquidation;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLiquidationId;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Mapper\WarehouseLiquidationMapper;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLiquidationRecord;

/**
 * Implementación Eloquent del repositorio de liquidaciones de bodega (lado de escritura). `save` es un
 * upsert por id.
 */
final readonly class EloquentWarehouseLiquidationRepository implements WarehouseLiquidationRepository
{
    public function __construct(
        private WarehouseLiquidationMapper $mapper = new WarehouseLiquidationMapper,
    ) {}

    public function nextIdentity(): WarehouseLiquidationId
    {
        return WarehouseLiquidationId::generate();
    }

    public function save(WarehouseLiquidation $liquidation): void
    {
        $row = $this->mapper->toRow($liquidation);
        WarehouseLiquidationRecord::query()->updateOrCreate(['id' => $row['id']], $row);
    }

    public function findById(WarehouseLiquidationId $id): ?WarehouseLiquidation
    {
        $record = WarehouseLiquidationRecord::query()->find($id->toString());

        return $record instanceof WarehouseLiquidationRecord ? $this->mapper->toDomain($record) : null;
    }

    public function referenceExists(string $nodeId, string $reference): bool
    {
        return WarehouseLiquidationRecord::query()
            ->where('node_id', $nodeId)
            ->where('reference', trim($reference))
            ->exists();
    }
}
