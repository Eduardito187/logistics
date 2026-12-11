<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Mapper;

use DateTimeImmutable;
use Logistics\Warehouse\Domain\Model\LocationStock;
use Logistics\Warehouse\Domain\ValueObject\LocationStockId;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLocationInventoryRecord;

/**
 * Traduce entre el agregado LocationStock (dominio) y su fila Eloquent, incluida la dimensión de
 * lote/serie/vencimiento (W-003/W-087; nullable y retrocompatible).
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
            $record->lot,
            $record->serial,
            $record->expires_at instanceof DateTimeImmutable ? $record->expires_at : null,
        );
    }

    /**
     * Fila de la tabla `warehouse_location_inventory`.
     *
     * @return array{id: string, location_id: string, node_id: string, sku: string, lot: ?string, serial: ?string, expires_at: ?string, quantity: int, reserved: int}
     */
    public function toRow(LocationStock $stock): array
    {
        return [
            'id' => $stock->id()->toString(),
            'location_id' => $stock->locationId()->toString(),
            'node_id' => $stock->nodeId(),
            'sku' => $stock->sku(),
            'lot' => $stock->lot(),
            'serial' => $stock->serial(),
            'expires_at' => $stock->expiresAt()?->format('Y-m-d'),
            'quantity' => $stock->quantity(),
            'reserved' => $stock->reserved(),
        ];
    }
}
