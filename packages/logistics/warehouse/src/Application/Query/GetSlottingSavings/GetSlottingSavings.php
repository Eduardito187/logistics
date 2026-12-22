<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetSlottingSavings;

use Logistics\Shared\Application\Query\Query;

/**
 * Consulta el ahorro MEDIDO del auto-slotting de un nodo (B2): el acumulado "antes/después" de los movimientos
 * ya aplicados (metros al frente de picking, unidades reubicadas, cantidad de movimientos). Es la evidencia de
 * que el lazo entrega valor.
 */
final readonly class GetSlottingSavings implements Query
{
    public function __construct(
        public string $nodeId,
    ) {}
}
