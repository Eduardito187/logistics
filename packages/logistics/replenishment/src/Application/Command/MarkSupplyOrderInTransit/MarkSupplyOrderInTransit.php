<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Command\MarkSupplyOrderInTransit;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de poner en tránsito una orden de abastecimiento (approved → in_transit).
 */
final readonly class MarkSupplyOrderInTransit implements Command
{
    public function __construct(
        public string $supplyOrderId,
    ) {}
}
