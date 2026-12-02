<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se reservó cantidad de un SKU en una ubicación para un pick en curso: queda comprometida (no disponible
 * para otra reserva) pero todavía físicamente en el estante hasta confirmar.
 */
final readonly class PickReserved extends BaseDomainEvent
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
        return 'warehouse.pick_reserved';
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
