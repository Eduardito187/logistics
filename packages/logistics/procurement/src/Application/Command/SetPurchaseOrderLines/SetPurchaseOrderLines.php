<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\Command\SetPurchaseOrderLines;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de reemplazar las líneas de una orden de compra (solo en borrador).
 */
final readonly class SetPurchaseOrderLines implements Command
{
    /**
     * @param list<array{sku: string, quantity: int, unit_cost_cents: int}> $lines
     */
    public function __construct(
        public string $purchaseOrderId,
        public array $lines,
    ) {}
}
