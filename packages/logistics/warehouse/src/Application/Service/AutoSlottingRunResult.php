<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Service;

/**
 * Resultado de una corrida del auto-apply de slotting (B2) sobre un nodo: si el auto-apply estaba habilitado
 * (opt-in), cuántos movimientos se aplicaron/omitieron y los metros ahorrados. `enabled=false` significa que la
 * corrida no movió nada porque el flag está apagado (el estado por defecto: siempre requiere aprobación humana).
 */
final readonly class AutoSlottingRunResult
{
    public function __construct(
        public bool $enabled,
        public int $applied,
        public int $skipped,
        public float $metersSaved,
    ) {}

    public static function disabled(): self
    {
        return new self(false, 0, 0, 0.0);
    }

    public static function noop(): self
    {
        return new self(true, 0, 0, 0.0);
    }
}
