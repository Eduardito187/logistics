<?php

declare(strict_types=1);

namespace Commerce\Catalog\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Cambió la prioridad operativa de un producto (F3 catálogo): hot | normal. El payload lleva el SKU
 * canónico y la prioridad, para que los consumidores (preparación/planificación) prioricen sin volver a
 * consultar el catálogo.
 */
final readonly class ProductPriorityChanged extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $canonicalSku,
        public string $priority,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'catalog.product_priority_changed';
    }

    public function payload(): array
    {
        return [
            'canonical_sku' => $this->canonicalSku,
            'priority' => $this->priority,
        ];
    }
}
