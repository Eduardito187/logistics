<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository;

use Logistics\Warehouse\Domain\Contract\LocationStockRepository;
use Logistics\Warehouse\Domain\Model\LocationStock;
use Logistics\Warehouse\Domain\ValueObject\LocationStockId;
use Logistics\Warehouse\Domain\ValueObject\StockMovement;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Mapper\LocationStockMapper;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLocationInventoryRecord;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseStockMovementRecord;

/**
 * Implementación Eloquent del repositorio de inventario por ubicación (lado de escritura). `save` es un
 * upsert por id; el ledger de movimientos es append-only.
 */
final readonly class EloquentLocationStockRepository implements LocationStockRepository
{
    public function __construct(
        private LocationStockMapper $mapper = new LocationStockMapper,
    ) {}

    public function nextIdentity(): LocationStockId
    {
        return LocationStockId::generate();
    }

    public function save(LocationStock $stock): void
    {
        $row = $this->mapper->toRow($stock);
        WarehouseLocationInventoryRecord::query()->updateOrCreate(['id' => $row['id']], $row);
    }

    public function findById(LocationStockId $id): ?LocationStock
    {
        $record = WarehouseLocationInventoryRecord::query()->find($id->toString());

        return $record instanceof WarehouseLocationInventoryRecord ? $this->mapper->toDomain($record) : null;
    }

    public function findByLocationAndSku(WarehouseLocationId $locationId, string $sku): ?LocationStock
    {
        $record = WarehouseLocationInventoryRecord::query()
            ->where('location_id', $locationId->toString())
            ->where('sku', trim($sku))
            ->first();

        return $record instanceof WarehouseLocationInventoryRecord ? $this->mapper->toDomain($record) : null;
    }

    public function appendMovement(StockMovement $movement): void
    {
        WarehouseStockMovementRecord::query()->create([
            'id' => LocationStockId::generate()->toString(),
            'location_stock_id' => $movement->locationStockId->toString(),
            'location_id' => $movement->locationId->toString(),
            'node_id' => $movement->nodeId,
            'sku' => $movement->sku,
            'delta' => $movement->delta,
            'reason' => $movement->reason,
            'occurred_at' => $movement->occurredAt->format('Y-m-d H:i:sP'),
        ]);
    }
}
