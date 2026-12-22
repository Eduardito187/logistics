<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

/**
 * Sugerencia de re-slotting (AI-001): mover un SKU de un bin a otro para acercar la mercadería de alta
 * rotación al frente de picking / muelle. Lleva el "antes/después" que el gemelo 3D pinta (bin de origen,
 * bin de destino y la distancia a la salida en cada caso) y la razón legible (en inglés, como la
 * SlottingPolicy). PHP puro, inmutable; solo describe la sugerencia, no la aplica.
 *
 * `productLabel` es «Nombre (SKU)» (nunca "bulto", regla de etiquetado); los codes son legibles (nunca UUID).
 */
final readonly class SlottingMove
{
    public function __construct(
        public string $sku,
        public string $productLabel,
        public string $rotationClass,
        public string $fromLocationId,
        public string $fromCode,
        public string $fromPathLabel,
        public ?float $fromDistanceToExit,
        public string $toLocationId,
        public string $toCode,
        public string $toPathLabel,
        public ?float $toDistanceToExit,
        public float $gainScore,
        public string $reason,
    ) {}

    /**
     * Confianza de la propuesta en [0..1]: la FRACCIÓN del trayecto a la salida que elimina el movimiento
     * (ganancia ÷ distancia de origen). Un reslot que acerca el SKU a la mitad del camino da 0.5; uno que lo
     * deja casi en la salida, cerca de 1. Es la señal determinista (sin ML) que compara el auto-apply contra su
     * umbral: cuanto más alta, más seguro es adelantar ese SKU. Sin distancia de origen conocida, 0 (no se
     * auto-aplica nada a ciegas).
     */
    public function confidence(): float
    {
        if ($this->fromDistanceToExit === null || $this->fromDistanceToExit <= 0.0) {
            return 0.0;
        }

        $fraction = $this->gainScore / $this->fromDistanceToExit;

        return max(0.0, min(1.0, round($fraction, 4)));
    }
}
