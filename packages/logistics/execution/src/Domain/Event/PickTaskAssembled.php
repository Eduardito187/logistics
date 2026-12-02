<?php

declare(strict_types=1);

namespace Logistics\Execution\Domain\Event;

use DateTimeImmutable;
use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se armó la lista de picking de un envío: qué bultos recoger y de qué nodo. El preparador la recibe como
 * worklist. Nodos y envío referenciados por id string: no se acopla a otros contextos.
 */
final readonly class PickTaskAssembled extends BaseDomainEvent
{
    public function __construct(
        string $pickTaskId,
        public string $shipmentId,
        public string $nodeId,
        public int $lineCount,
        DateTimeImmutable $occurredAt,
    ) {
        parent::__construct($pickTaskId, null, $occurredAt);
    }

    public function eventName(): string
    {
        return 'execution.pick_task_assembled';
    }

    public function payload(): array
    {
        return [
            'pick_task_id' => $this->aggregateId,
            'shipment_id' => $this->shipmentId,
            'node_id' => $this->nodeId,
            'line_count' => $this->lineCount,
        ];
    }
}
