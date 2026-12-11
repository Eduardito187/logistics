<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Una reserva de picking identificable quedó RESUELTA (W-002/W-088): confirmada (el pick salió del estante),
 * liberada (pick cancelado/reprogramado) o vencida (el barrido del TTL la soltó). El campo `resolution`
 * distingue el desenlace. Hoy sin consumidor (cae al dispatcher por defecto del outbox).
 */
final readonly class PickReservationResolved extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $nodeId,
        public string $locationId,
        public string $sku,
        public int $quantity,
        public string $pickRef,
        public ?string $orderRef,
        /** Desenlace: 'confirmed' | 'released' | 'expired'. */
        public string $resolution,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'warehouse.pick_reservation_resolved';
    }

    public function payload(): array
    {
        return [
            'node_id' => $this->nodeId,
            'location_id' => $this->locationId,
            'sku' => $this->sku,
            'quantity' => $this->quantity,
            'pick_ref' => $this->pickRef,
            'order_ref' => $this->orderRef,
            'resolution' => $this->resolution,
        ];
    }
}
