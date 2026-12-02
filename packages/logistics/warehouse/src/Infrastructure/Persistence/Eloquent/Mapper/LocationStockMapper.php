<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Mapper;

use Logistics\Warehouse\Domain\Model\LocationStock;
use Logistics\Warehouse\Domain\ValueObject\LocationStockId;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLocationInventoryRecord;

/**
 * Traduce entre el agregado LocationStock (dominio) y su fila Eloquent.
 */
final class LocationStockMapper
{
    public function toDomain(WarehouseLocationInventoryRecord $record): LocationStock
    {
        return LocationStock::reconstitute(
            LocationStockId::fromString($record->id),
            WarehouseLocationId::fromString($record->location_id),
            $record->node_id,
            $record->sku,
            $record->quantity,
            $record->reserved,
        );
    }

    /**
     * Fila de la tabla `warehouse_location_inventory`.
     *
     * @return array{id: string, location_id: string, node_id: string, sku: string, quantity: int, reserved: int}
     */
    public function toRow(LocationStock $stock): array
    {
        return [
            'id' => $stock->id()->toString(),
            'location_id' => $stock->locationId()->toString(),
            'node_id' => $stock->nodeId(),
            'sku' => $stock->sku(),
            'quantity' => $stock->quantity(),
            'reserved' => $stock->reserved(),
        ];
    }
}
