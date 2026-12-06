<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Command\DispatchCollectionOrder;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de despachar una orden de recojo (draft → dispatched): asigna vehículo y fecha; emite el PIN.
 */
final readonly class DispatchCollectionOrder implements Command
{
    public function __construct(
        public string $collectionOrderId,
        public string $vehicleId,
        public string $date,
    ) {}
}
