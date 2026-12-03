<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\Command\ReceivePurchaseOrder;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de recibir mercadería contra una orden de compra (total o parcial).
 */
final readonly class ReceivePurchaseOrder implements Command
{
    /**
     * @param list<array{sku: string, accepted: int, expiresAt?: ?string}> $lines
     */
    public function __construct(
        public string $purchaseOrderId,
        public string $warehouseId,
        public array $lines,
    ) {}
}
