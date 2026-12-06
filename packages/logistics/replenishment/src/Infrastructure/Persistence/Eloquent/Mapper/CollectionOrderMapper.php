<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Mapper;

use Logistics\Replenishment\Domain\Model\CollectionOrder;
use Logistics\Replenishment\Domain\ValueObject\CollectionOrderId;
use Logistics\Replenishment\Domain\ValueObject\CollectionOrderStatus;
use Logistics\Replenishment\Domain\ValueObject\PickupPoint;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Model\CollectionOrderRecord;

/**
 * Traduce entre el agregado CollectionOrder (dominio) y su fila Eloquent (cabecera + puntos JSONB).
 */
final class CollectionOrderMapper
{
    public function toDomain(CollectionOrderRecord $record): CollectionOrder
    {
        $pickups = [];
        foreach ($record->pickups as $pickup) {
            if (is_array($pickup)) {
                /** @var array{node_id: string, lat?: float|int|string|null, lng?: float|int|string|null, address?: ?string} $pickup */
                $pickups[] = PickupPoint::fromArray($pickup);
            }
        }

        $date = $record->date;

        return CollectionOrder::reconstitute(
            CollectionOrderId::fromString($record->id),
            $record->reference,
            $pickups,
            $record->consolidation_node_id,
            CollectionOrderStatus::fromLoose($record->status),
            $record->vehicle_id,
            is_string($date) && $date !== '' ? substr($date, 0, 10) : null,
        );
    }

    /**
     * @return array{id: string, reference: string, consolidation_node_id: string, status: string, vehicle_id: ?string, date: ?string, pickups: list<array{node_id: string, lat: ?float, lng: ?float, address: ?string}>}
     */
    public function toRow(CollectionOrder $order): array
    {
        return [
            'id' => $order->id()->toString(),
            'reference' => $order->reference(),
            'consolidation_node_id' => $order->consolidationNodeId(),
            'status' => $order->status()->value,
            'vehicle_id' => $order->vehicleId(),
            'date' => $order->date(),
            'pickups' => array_values(array_map(
                static fn (PickupPoint $pickup): array => $pickup->toArray(),
                $order->pickups(),
            )),
        ];
    }
}
