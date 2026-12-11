<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se abrió una reserva de picking IDENTIFICABLE (W-002/W-088): quedó comprometida una cantidad de un SKU en
 * una ubicación concreta a nombre de un `pick_ref` (y opcionalmente de un `order_ref`), con un vencimiento.
 * Hoy sin consumidor (cae al dispatcher por defecto del outbox); abre el enganche con shipments/execution y
 * con la sincronización a SAP (W-080) sin cambiar nada más.
 */
final readonly class PickReservationOpened extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $nodeId,
        public string $locationId,
        public string $locationStockId,
        public string $sku,
        public int $quantity,
        public string $pickRef,
        public ?string $orderRef,
        public ?string $lot,
        public ?string $serial,
        public ?string $expiresAt,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'warehouse.pick_reservation_opened';
    }

    public function payload(): array
    {
        return [
            'node_id' => $this->nodeId,
            'location_id' => $this->locationId,
            'location_stock_id' => $this->locationStockId,
            'sku' => $this->sku,
            'quantity' => $this->quantity,
            'pick_ref' => $this->pickRef,
            'order_ref' => $this->orderRef,
            'lot' => $this->lot,
            'serial' => $this->serial,
            'expires_at' => $this->expiresAt,
        ];
    }
}
