<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Application\Command\CreateSupplyOrder;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de crear una orden de abastecimiento/reposición (nace en borrador).
 */
final readonly class CreateSupplyOrder implements Command
{
    /**
     * @param list<array{sku: string, quantity: int}> $lines
     */
    public function __construct(
        public string $originNodeId,
        public string $destinationNodeId,
        public array $lines,
    ) {}
}
