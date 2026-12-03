<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\Command\SuspendSupplier;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de suspender a un proveedor.
 */
final readonly class SuspendSupplier implements Command
{
    public function __construct(
        public string $supplierId,
    ) {}
}
