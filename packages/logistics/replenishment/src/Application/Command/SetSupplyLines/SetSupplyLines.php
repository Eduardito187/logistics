<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Command\SetSupplyLines;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de reemplazar las líneas de una orden de abastecimiento (solo en borrador).
 */
final readonly class SetSupplyLines implements Command
{
    /**
     * @param list<array{sku: string, quantity: int}> $lines
     */
    public function __construct(
        public string $supplyOrderId,
        public array $lines,
    ) {}
}
