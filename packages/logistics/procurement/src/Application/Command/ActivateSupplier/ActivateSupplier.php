<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\Command\ActivateSupplier;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de activar (o reactivar) a un proveedor.
 */
final readonly class ActivateSupplier implements Command
{
    public function __construct(
        public string $supplierId,
    ) {}
}
