<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Command\MarkSupplyOrderReceived;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de marcar recibida en destino una orden de abastecimiento (in_transit → received).
 */
final readonly class MarkSupplyOrderReceived implements Command
{
    public function __construct(
        public string $supplyOrderId,
    ) {}
}
