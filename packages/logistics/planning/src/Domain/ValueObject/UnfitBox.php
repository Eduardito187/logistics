<?php

declare(strict_types=1);

namespace Logistics\Planning\Domain\ValueObject;

/**
 * Un grupo de bultos que NO entraron en el cajón de carga, agrupados por SKU + etiqueta, con la cantidad
 * que quedó fuera y el motivo: 'overflow' (se acabó el espacio del cajón) o 'no_dimensions' (el bulto no
 * tiene medidas en el catálogo y no se puede ubicar en 3D).
 *
 * Dato puro, inmutable, de salida del planificador de carga (para el panel de sugerencias).
 */
final readonly class UnfitBox
{
    public const string REASON_OVERFLOW = 'overflow';

    public const string REASON_NO_DIMENSIONS = 'no_dimensions';

    public function __construct(
        public string $sku,
        public string $label,
        public int $quantity,
        public string $reason,
    ) {}
}
