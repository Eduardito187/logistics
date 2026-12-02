<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Una ubicación quedó fuera de uso (no recibe ni entrega mercadería hasta reactivarse).
 */
final readonly class LocationDeactivated extends BaseDomainEvent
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
        return 'warehouse.location_deactivated';
    }

    public function payload(): array
    {
        return [
            'node_id' => $this->nodeId,
            'code' => $this->code,
        ];
    }
}
