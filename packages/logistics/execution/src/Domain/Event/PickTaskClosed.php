<?php

declare(strict_types=1);

namespace Logistics\Execution\Domain\Event;

use DateTimeImmutable;
use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * La lista de picking se cerró: todos los bultos fueron recogidos. El envío queda listo para carga/salida.
 */
final readonly class PickTaskClosed extends BaseDomainEvent
{
    public function __construct(
        string $pickTaskId,
        public string $shipmentId,
        public string $nodeId,
        public int $pickedCount,
        DateTimeImmutable $occurredAt,
    ) {
        parent::__construct($pickTaskId, null, $occurredAt);
    }

    public function eventName(): string
    {
        return 'execution.pick_task_closed';
    }

    public function payload(): array
    {
        return [
            'pick_task_id' => $this->aggregateId,
            'shipment_id' => $this->shipmentId,
            'node_id' => $this->nodeId,
            'picked_count' => $this->pickedCount,
        ];
    }
}
