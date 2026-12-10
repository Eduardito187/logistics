<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Mapper;

use Logistics\Warehouse\Domain\Model\WarehouseLocation;
use Logistics\Warehouse\Domain\ValueObject\BinGeometry;
use Logistics\Warehouse\Domain\ValueObject\LocationKind;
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
            $this->geometryOf($record),
            LocationKind::fromLoose($record->kind),
        );
    }

    /**
     * Fila de la tabla `warehouse_locations`.
     *
     * @return array{id: string, node_id: string, code: string, zone: string, aisle: ?string, rack: ?string, bin: ?string, active: bool, kind: string, pos_x: ?float, pos_y: ?float, pos_z: ?float, dim_w: ?float, dim_d: ?float, dim_h: ?float, max_weight_kg: ?float, max_volume_m3: ?float}
     */
    public function toRow(WarehouseLocation $location): array
    {
        $path = $location->path();
        $geometry = $location->geometry();

        return [
            'id' => $location->id()->toString(),
            'node_id' => $location->nodeId(),
            'code' => $location->code(),
            'zone' => $path->zone,
            'aisle' => $path->aisle,
            'rack' => $path->rack,
            'bin' => $path->bin,
            'active' => $location->isActive(),
            // Tipo físico (OLA VI): estantería/estante/armario; presentacional para el gemelo 3D.
            'kind' => $location->kind()->value,
            // Geometría espacial (OLA VI, F11.1): null si la ubicación todavía no fue mapeada.
            'pos_x' => $geometry?->x,
            'pos_y' => $geometry?->y,
            'pos_z' => $geometry?->z,
            'dim_w' => $geometry?->w,
            'dim_d' => $geometry?->d,
            'dim_h' => $geometry?->h,
            'max_weight_kg' => $geometry?->maxWeightKg,
            'max_volume_m3' => $geometry?->maxVolumeM3,
        ];
    }

    /**
     * Reconstituye la geometría del bin desde la fila, o null si la ubicación no tiene posición/tamaño.
     * Las columnas decimal llegan como string; se convierten a float. La geometría exige posición y tamaño
     * completos (las tres coordenadas y los tres lados); la capacidad es opcional.
     */
    private function geometryOf(WarehouseLocationRecord $record): ?BinGeometry
    {
        $spatial = [$record->pos_x, $record->pos_y, $record->pos_z, $record->dim_w, $record->dim_d, $record->dim_h];
        foreach ($spatial as $value) {
            if ($value === null) {
                return null;
            }
        }

        return BinGeometry::of(
            (float) $record->pos_x,
            (float) $record->pos_y,
            (float) $record->pos_z,
            (float) $record->dim_w,
            (float) $record->dim_d,
            (float) $record->dim_h,
            $record->max_weight_kg !== null ? (float) $record->max_weight_kg : null,
            $record->max_volume_m3 !== null ? (float) $record->max_volume_m3 : null,
        );
    }
}
