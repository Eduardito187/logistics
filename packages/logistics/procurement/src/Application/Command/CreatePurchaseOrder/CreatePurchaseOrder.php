<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\Command\CreatePurchaseOrder;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de crear una orden de compra (en borrador) para un proveedor.
 */
final readonly class CreatePurchaseOrder implements Command
{
    /**
     * @param list<array{sku: string, quantity: int, unit_cost_cents: int}> $lines
     */
    public function __construct(
        public string $supplierId,
        public string $currency,
        public string $incoterm,
        public array $lines,
        // OC de importación: su recepción no crea stock directo (pasa por bonded/customs). Default false.
        public bool $isImport = false,
    ) {}
}
