<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Mapper;

use DateTimeImmutable;
use Logistics\Warehouse\Domain\Model\CycleCount;
use Logistics\Warehouse\Domain\ValueObject\CycleCountId;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseCycleCountRecord;

/**
 * Traduce entre el agregado CycleCount (dominio) y su fila Eloquent. El `counted_at` se guarda con offset
 * explícito (texto), igual que los demás timestamptz del contexto, para no sufrir el corrimiento de zona.
 */
final class CycleCountMapper
{
    public function toDomain(WarehouseCycleCountRecord $record): CycleCount
    {
        return CycleCount::reconstitute(
            CycleCountId::fromString($record->id),
            $record->node_id,
            WarehouseLocationId::fromString($record->location_id),
            $record->sku,
            $record->system_quantity,
            $record->counted_quantity,
            $record->delta,
            $record->counted_by,
            new DateTimeImmutable($record->counted_at),
        );
    }

    /**
     * Fila de la tabla `warehouse_cycle_counts`.
     *
     * @return array{id: string, node_id: string, location_id: string, sku: string, system_quantity: int, counted_quantity: int, delta: int, counted_by: ?string, counted_at: string}
     */
    public function toRow(CycleCount $cycleCount): array
    {
        return [
            'id' => $cycleCount->id()->toString(),
            'node_id' => $cycleCount->nodeId(),
            'location_id' => $cycleCount->locationId()->toString(),
            'sku' => $cycleCount->sku(),
            'system_quantity' => $cycleCount->systemQuantity(),
            'counted_quantity' => $cycleCount->countedQuantity(),
            'delta' => $cycleCount->delta(),
            'counted_by' => $cycleCount->countedBy(),
            'counted_at' => $cycleCount->countedAt()->format('Y-m-d\TH:i:sP'),
        ];
    }
}
