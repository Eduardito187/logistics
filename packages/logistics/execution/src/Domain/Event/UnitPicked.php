<?php

declare(strict_types=1);

namespace Logistics\Execution\Domain\Event;

use DateTimeImmutable;
use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se recogió un bulto de la lista de picking (confirmación por escaneo de etiqueta de bulto o de código de
 * barras del producto). Señal por bulto para el tiempo real del andén/preparación y para descontar el
 * inventario de la ubicación en el WMS.
 */
final readonly class UnitPicked extends BaseDomainEvent
{
    public function __construct(
        string $pickTaskId,
        public string $shipmentId,
        public string $nodeId,
        public string $unitId,
        public ?string $sku,
        public ?string $locationId,
        public int $quantity,
        DateTimeImmutable $occurredAt,
    ) {
        parent::__construct($pickTaskId, null, $occurredAt);
    }

    public function eventName(): string
    {
        return 'execution.unit_picked';
    }

    public function payload(): array
    {
        return [
            'pick_task_id' => $this->aggregateId,
            'shipment_id' => $this->shipmentId,
            'node_id' => $this->nodeId,
            'unit_id' => $this->unitId,
            'sku' => $this->sku,
            'location_id' => $this->locationId,
            'quantity' => $this->quantity,
        ];
    }
}
