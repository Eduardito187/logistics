<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\ReleasePickReservation;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de liberar `quantity` de una reserva de pick sin confirmar (pick cancelado/reprogramado): la
 * cantidad vuelve a estar disponible, sin tocar la cantidad vigente. Clave natural: ubicación + SKU.
 */
final readonly class ReleasePickReservation implements Command
{
    public function __construct(
        public string $locationId,
        public string $sku,
        public int $quantity,
    ) {}
}
