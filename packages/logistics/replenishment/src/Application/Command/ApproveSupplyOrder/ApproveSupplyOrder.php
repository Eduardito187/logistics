<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Command\ApproveSupplyOrder;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de aprobar una orden de abastecimiento (draft → approved; emite el evento PIN).
 */
final readonly class ApproveSupplyOrder implements Command
{
    public function __construct(
        public string $supplyOrderId,
    ) {}
}
