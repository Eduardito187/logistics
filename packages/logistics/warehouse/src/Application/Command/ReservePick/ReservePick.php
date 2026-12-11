<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\ReservePick;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de reservar `quantity` de un SKU en una ubicación para un pick en curso. Compromete la cantidad
 * (deja de estar disponible) sin sacarla aún del estante.
 *
 * Dos modos (W-002/W-088 · W-019/W-020):
 *  - IDENTIFICABLE: con `pickRef` (y opcionalmente `orderRef`) crea una reserva de primera clase, idempotente
 *    por `pickRef` (un reintento no duplica), con vencimiento (`ttlSeconds`) y actor del token auditado.
 *    Puede acotarse a un `lot`/`serial` concretos (W-003/W-087).
 *  - LEGADO: sin `pickRef` sólo mueve el contador agregado `reserved` (retrocompatible con el endpoint actual).
 *
 * El actor (`actorId`/`actorType`) lo inyecta el endpoint desde el token (memoria `scan-actor-from-sanctum-token`).
 */
final readonly class ReservePick implements Command
{
    public function __construct(
        public string $locationId,
        public string $sku,
        public int $quantity,
        public ?string $pickRef = null,
        public ?string $orderRef = null,
        public ?int $ttlSeconds = null,
        public ?string $lot = null,
        public ?string $serial = null,
        public ?string $actorId = null,
        public ?string $actorType = null,
    ) {}
}
