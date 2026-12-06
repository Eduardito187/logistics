<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\Command\CancelPurchaseOrder;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de cancelar una orden de compra (solo en borrador o aprobada, sin recepción previa).
 */
final readonly class CancelPurchaseOrder implements Command
{
    public function __construct(
        public string $purchaseOrderId,
    ) {}
}
