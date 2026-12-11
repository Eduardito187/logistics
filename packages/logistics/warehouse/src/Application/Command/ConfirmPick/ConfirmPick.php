<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\ConfirmPick;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de confirmar un pick de `quantity` de un SKU en una ubicación: la cantidad reservada deja
 * físicamente el estante (baja reserva y cantidad vigente).
 *
 * Con `pickRef` (W-019/W-020) confirma una reserva IDENTIFICABLE concreta —idempotente por `pickRef`, usa la
 * cantidad y la fila de inventario de la reserva, y `quantity` queda como dato de referencia—. Sin `pickRef`
 * opera por clave natural (ubicación + SKU) como el endpoint actual (legado). El actor sale del token.
 */
final readonly class ConfirmPick implements Command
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
