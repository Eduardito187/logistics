<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se dio de alta una ubicación de almacén en un nodo. Fundación del WMS propio (OLA 3.1).
 */
final readonly class LocationCreated extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $nodeId,
        public string $code,
        public string $zone,
        public ?string $aisle,
        public ?string $rack,
        public ?string $bin,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'warehouse.location_created';
    }

    public function payload(): array
    {
        return [
            'node_id' => $this->nodeId,
            'code' => $this->code,
            'zone' => $this->zone,
            'aisle' => $this->aisle,
            'rack' => $this->rack,
            'bin' => $this->bin,
        ];
    }
}
