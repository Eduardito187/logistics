<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Domain\ValueObject;

/**
 * Resultado de evaluar una {@see ReorderRule} contra el disponible real de un nodo ({@see ReorderGate}): si
 * hay que reponer y, en ese caso, la cantidad sugerida para llegar al nivel objetivo. Dato puro e inmutable.
 */
final readonly class ReorderDecision
{
    private function __construct(
        public bool $shouldReorder,
        public int $suggestedQuantity,
    ) {}

    /**
     * El nodo está por debajo del umbral: se sugiere reponer `quantity` unidades (nivel objetivo − disponible).
     */
    public static function reorder(int $quantity): self
    {
        return new self(true, max(0, $quantity));
    }

    /**
     * El nodo no necesita reposición (regla inactiva o disponible por encima del punto de reorden).
     */
    public static function skip(): self
    {
        return new self(false, 0);
    }
}
