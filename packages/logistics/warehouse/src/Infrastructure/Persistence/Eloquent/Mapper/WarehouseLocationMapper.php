<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Mapper;

use Logistics\Warehouse\Domain\Model\WarehouseLocation;
use Logistics\Warehouse\Domain\ValueObject\LocationPath;
use Logistics\Warehouse\Domain\ValueObject\LocationStatus;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLocationRecord;

/**
 * Traduce entre el agregado WarehouseLocation (dominio) y su fila Eloquent. Único punto que conoce ambos.
 */
final class WarehouseLocationMapper
{
    public function toDomain(WarehouseLocationRecord $record): WarehouseLocation
    {
        return WarehouseLocation::reconstitute(
            WarehouseLocationId::fromString($record->id),
            $record->node_id,
            $record->code,
            LocationPath::of($record->zone, $record->aisle, $record->rack, $record->bin),
            $record->active ? LocationStatus::Active : LocationStatus::Inactive,
        );
    }

    /**
     * Fila de la tabla `warehouse_locations`.
     *
     * @return array{id: string, node_id: string, code: string, zone: string, aisle: ?string, rack: ?string, bin: ?string, active: bool}
     */
    public function toRow(WarehouseLocation $location): array
    {
        $path = $location->path();

        return [
            'id' => $location->id()->toString(),
            'node_id' => $location->nodeId(),
            'code' => $location->code(),
            'zone' => $path->zone,
            'aisle' => $path->aisle,
            'rack' => $path->rack,
            'bin' => $path->bin,
            'active' => $location->isActive(),
        ];
    }
}
