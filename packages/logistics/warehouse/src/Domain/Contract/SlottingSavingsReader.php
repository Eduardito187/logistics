<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Contract;

use Logistics\Warehouse\Domain\ValueObject\SlottingSavings;

/**
 * Lado de LECTURA del ahorro de auto-slotting (B2): agrega los movimientos ya aplicados de un nodo para medir
 * la ganancia del lazo (metros ahorrados al frente de picking). La implementación vive en Infrastructure.
 */
interface SlottingSavingsReader
{
    /**
     * Ahorro acumulado de los reslots aplicados en un nodo. Vacío si el nodo no tiene movimientos aplicados.
     */
    public function forNode(string $nodeId): SlottingSavings;
}
