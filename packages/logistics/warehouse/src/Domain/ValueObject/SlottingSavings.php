<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

/**
 * Ahorro MEDIDO del auto-slotting de un nodo (B2): el acumulado del "antes/después" de los movimientos ya
 * aplicados. Es la evidencia de que el lazo entrega valor (aceptación B2: ganancia medida > 0).
 *
 * `metersSaved` suma las ganancias (metros al frente de picking) de todos los reslots aplicados; `unitsMoved`
 * las unidades reubicadas; `movesApplied` la cantidad de movimientos. PHP puro, inmutable.
 */
final readonly class SlottingSavings
{
    public function __construct(
        public int $movesApplied,
        public int $unitsMoved,
        public float $metersSaved,
    ) {}

    public static function empty(): self
    {
        return new self(0, 0, 0.0);
    }
}
