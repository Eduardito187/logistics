<?php

declare(strict_types=1);

namespace Commerce\Catalog\Application\Command\SetProductPriority;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de fijar la prioridad operativa de un producto (F3 catálogo): hot | normal.
 *
 * El producto se identifica por su id (admin) o por su SKU canónico (integraciones); si vienen ambos,
 * manda el id. La prioridad se valida (case-insensitive) en el VO ProductPriority.
 */
final readonly class SetProductPriority implements Command
{
    public function __construct(
        public ?string $productId = null,
        public ?string $sku = null,
        public string $priority = 'normal',
    ) {}
}
