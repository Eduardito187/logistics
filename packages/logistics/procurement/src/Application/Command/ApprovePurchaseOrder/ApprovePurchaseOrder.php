<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\Command\ApprovePurchaseOrder;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de aprobar una orden de compra (borrador → aprobada).
 */
final readonly class ApprovePurchaseOrder implements Command
{
    public function __construct(
        public string $purchaseOrderId,
    ) {}
}
