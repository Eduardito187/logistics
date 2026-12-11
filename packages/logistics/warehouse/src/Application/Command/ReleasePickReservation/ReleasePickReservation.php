<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\ReleasePickReservation;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de liberar `quantity` de una reserva de pick sin confirmar (pick cancelado/reprogramado): la
 * cantidad vuelve a estar disponible, sin tocar la cantidad vigente.
 *
 * Con `pickRef` (W-019/W-020) libera una reserva IDENTIFICABLE concreta —idempotente por `pickRef`, usa su
 * cantidad y su fila de inventario—. Sin `pickRef` opera por clave natural (ubicación + SKU) como el endpoint
 * actual (legado). El actor sale del token.
 */
final readonly class ReleasePickReservation implements Command
{
    public function __construct(
        public string $locationId,
        public string $sku,
        public int $quantity,
        public ?string $pickRef = null,
        public ?string $actorId = null,
        public ?string $actorType = null,
    ) {}
}
