<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\ConfirmPick;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de confirmar un pick de `quantity` de un SKU en una ubicación: la cantidad reservada deja
 * físicamente el estante (baja reserva y cantidad vigente). Identifica el inventario por su clave natural.
 */
final readonly class ConfirmPick implements Command
{
    public function __construct(
        public string $locationId,
        public string $sku,
        public int $quantity,
    ) {}
}
