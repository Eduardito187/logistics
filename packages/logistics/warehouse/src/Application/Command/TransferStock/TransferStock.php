<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\TransferStock;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de transferir `quantity` de un SKU de una ubicación origen a una ubicación destino (W-004/W-089):
 * inter-bin (mismo nodo) o inter-nodo. Atómica y de doble asiento en el ledger (salida en el origen, entrada
 * en el destino), idempotente por `transferRef` (un reintento no mueve stock dos veces).
 *
 * Puede acotarse a un `lot`/`serial` concretos (W-003/W-087); el vencimiento del lote viaja con la mercadería.
 * El actor (`actorId`/`actorType`) lo inyecta el endpoint desde el token.
 */
final readonly class TransferStock implements Command
{
    public function __construct(
        public string $originLocationId,
        public string $destinationLocationId,
        public string $sku,
        public int $quantity,
        public string $transferRef,
        public ?string $lot = null,
        public ?string $serial = null,
        public ?string $actorId = null,
        public ?string $actorType = null,
    ) {}
}
