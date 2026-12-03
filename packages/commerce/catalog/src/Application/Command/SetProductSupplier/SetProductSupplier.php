<?php

declare(strict_types=1);

namespace Commerce\Catalog\Application\Command\SetProductSupplier;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de asignar (reemplazar) la referencia de proveedor de un producto (F4.2).
 *
 * El producto se identifica por su id (admin) o por su SKU canónico (integraciones); si vienen ambos,
 * manda el id. Código y nombre son opcionales: enviarlos vacíos limpia la referencia.
 */
final readonly class SetProductSupplier implements Command
{
    public function __construct(
        public ?string $productId = null,
        public ?string $sku = null,
        public ?string $code = null,
        public ?string $name = null,
    ) {}
}
