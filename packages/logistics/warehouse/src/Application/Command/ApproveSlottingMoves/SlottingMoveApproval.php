<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\ApproveSlottingMoves;

use Logistics\Warehouse\Domain\Service\SlottingAdvisor;

/**
 * Un movimiento del plan de auto-slotting marcado para APLICAR (B2): la identidad de la propuesta más su
 * métrica "antes/después" (ya calculada por el {@see SlottingAdvisor}).
 *
 * La CANTIDAD no viaja acá: la resuelve el handler desde el saldo DISPONIBLE vivo del SKU en el bin de origen
 * (fuente autoritativa), nunca se confía al cliente. `moveKey` es la clave estable por propuesta
 * (nodo|sku|origen|destino) que da idempotencia: reaplicarla no mueve stock dos veces.
 */
final readonly class SlottingMoveApproval
{
    public function __construct(
        public string $moveKey,
        public string $sku,
        public string $originLocationId,
        public string $destinationLocationId,
        public ?float $distanceBeforeM,
        public ?float $distanceAfterM,
        public float $gainM,
        public float $confidence,
    ) {}
}
