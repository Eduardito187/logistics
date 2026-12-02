<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\ReservePick;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de reservar `quantity` de un SKU en una ubicación para un pick en curso. Compromete la cantidad
 * (deja de estar disponible) sin sacarla aún del estante. Identifica el inventario por su clave natural.
 */
final readonly class ReservePick implements Command
{
    public function __construct(
        public string $locationId,
        public string $sku,
        public int $quantity,
    ) {}
}
