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
}
