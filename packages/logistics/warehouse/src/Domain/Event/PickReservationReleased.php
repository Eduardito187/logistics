<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se liberó una reserva de pick sin confirmar (pick cancelado o reprogramado): la cantidad vuelve a estar
 * disponible. No toca la cantidad vigente (nunca dejó el estante), solo baja `reserved`.
 */
final readonly class PickReservationReleased extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $locationId,
        public string $nodeId,
        public string $sku,
        public int $quantity,
        public int $reservedAfter,
        public int $availableAfter,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'warehouse.pick_reservation_released';
    }

    public function payload(): array
    {
        return [
            'location_id' => $this->locationId,
            'node_id' => $this->nodeId,
            'sku' => $this->sku,
            'quantity' => $this->quantity,
            'reserved_after' => $this->reservedAfter,
            'available_after' => $this->availableAfter,
        ];
    }
}
