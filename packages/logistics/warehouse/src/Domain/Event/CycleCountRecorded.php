<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se registró un conteo cíclico de un SKU en una ubicación (F10.2): la cantidad física contada frente a la
 * cantidad del sistema, con su diferencia (`delta`). Es el asiento de AUDITORÍA del conteo; se graba SIEMPRE,
 * aunque no haya diferencia. El ajuste del inventario (si `delta != 0`) lo publica el agregado LocationStock
 * en su propio evento; este evento es la traza del conteo.
 */
final readonly class CycleCountRecorded extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $nodeId,
        public string $locationId,
        public string $sku,
        public int $systemQuantity,
        public int $countedQuantity,
        public int $delta,
        public ?string $countedBy,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'warehouse.cycle_count_recorded';
    }

    public function payload(): array
    {
        return [
            'node_id' => $this->nodeId,
            'location_id' => $this->locationId,
            'sku' => $this->sku,
            'system_quantity' => $this->systemQuantity,
            'counted_quantity' => $this->countedQuantity,
            'delta' => $this->delta,
            'counted_by' => $this->countedBy,
        ];
    }
}
