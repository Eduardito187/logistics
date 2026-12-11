<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Mapper;

use DateTimeImmutable;
use Logistics\Warehouse\Domain\Model\PickReservation;
use Logistics\Warehouse\Domain\ValueObject\LocationStockId;
use Logistics\Warehouse\Domain\ValueObject\PickReservationId;
use Logistics\Warehouse\Domain\ValueObject\PickReservationStatus;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehousePickReservationRecord;

/**
 * Traduce entre el agregado PickReservation (dominio) y su fila Eloquent.
 */
final class PickReservationMapper
{
    /** Formato de fecha-hora con offset usado al persistir las columnas timestamptz. */
    private const string DATETIME_FORMAT = 'Y-m-d H:i:sP';

    public function toDomain(WarehousePickReservationRecord $record): PickReservation
    {
        return PickReservation::reconstitute(
            PickReservationId::fromString($record->id),
            $record->node_id,
            WarehouseLocationId::fromString($record->location_id),
            LocationStockId::fromString($record->location_stock_id),
            $record->sku,
            $record->lot,
            $record->serial,
            $record->qty,
            $record->pick_ref,
            $record->order_ref,
            PickReservationStatus::fromString($record->status),
            $record->expires_at instanceof DateTimeImmutable ? $record->expires_at : null,
            $record->actor_id,
            $record->actor_type,
            $record->created_at,
            $record->resolved_at instanceof DateTimeImmutable ? $record->resolved_at : null,
        );
    }

    /**
     * Fila de la tabla `warehouse_pick_reservations`.
     *
     * @return array<string, mixed>
     */
    public function toRow(PickReservation $reservation): array
    {
        return [
            'id' => $reservation->id()->toString(),
            'node_id' => $reservation->nodeId(),
            'location_id' => $reservation->locationId()->toString(),
            'location_stock_id' => $reservation->locationStockId()->toString(),
            'sku' => $reservation->sku(),
            'lot' => $reservation->lot(),
            'serial' => $reservation->serial(),
            'qty' => $reservation->quantity(),
            'pick_ref' => $reservation->pickRef(),
            'order_ref' => $reservation->orderRef(),
            'status' => $reservation->status()->value,
            'expires_at' => $reservation->expiresAt()?->format(self::DATETIME_FORMAT),
            'actor_id' => $reservation->actorId(),
            'actor_type' => $reservation->actorType(),
            'created_at' => $reservation->createdAt()->format(self::DATETIME_FORMAT),
            'resolved_at' => $reservation->resolvedAt()?->format(self::DATETIME_FORMAT),
        ];
    }
}
