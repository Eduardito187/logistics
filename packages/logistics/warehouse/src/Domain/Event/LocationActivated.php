<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Una ubicación volvió a estar operativa (recibe y entrega mercadería).
 */
final readonly class LocationActivated extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $nodeId,
        public string $code,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'warehouse.location_activated';
    }

    public function payload(): array
    {
        return [
            'node_id' => $this->nodeId,
            'code' => $this->code,
        ];
    }
}
