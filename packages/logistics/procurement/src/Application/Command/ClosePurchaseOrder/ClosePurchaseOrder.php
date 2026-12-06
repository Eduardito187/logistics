<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\Command\ClosePurchaseOrder;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de cerrar una orden de compra (recibida total o parcialmente → cerrada).
 */
final readonly class ClosePurchaseOrder implements Command
{
    public function __construct(
        public string $purchaseOrderId,
    ) {}
}
