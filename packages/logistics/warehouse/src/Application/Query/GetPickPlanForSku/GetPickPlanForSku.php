<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetPickPlanForSku;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide el plan de picking de un SKU: de qué ubicaciones recoger, ordenadas por cantidad DISPONIBLE
 * descendente (recoger primero de donde más hay libre), solo ubicaciones con disponible > 0. Acota a un
 * nodo si se indica. Es el insumo para reservar (ReservePick) y luego confirmar (ConfirmPick).
 */
final readonly class GetPickPlanForSku implements Query
{
    public function __construct(
        public string $sku,
        public ?string $nodeId = null,
        public int $limit = 100,
        public int $offset = 0,
    ) {}
}
