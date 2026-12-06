<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Command\CancelSupplyOrder;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de anular una orden de abastecimiento (draft|approved → cancelled), con un motivo.
 */
final readonly class CancelSupplyOrder implements Command
{
    public function __construct(
        public string $supplyOrderId,
        public string $reason,
    ) {}
}
