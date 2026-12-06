<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

/**
 * Un bin candidato para el slotting (OLA VI, F11.3), ya enriquecido por la capa Application: su identidad
 * legible, su geometría, la distancia a la salida (null si no hay layout/coords), la capacidad RESTANTE en
 * peso y volumen (null si no se conoce) y si ya contiene el SKU que se va a ubicar (consolidación).
 *
 * PHP puro, inmutable. La SlottingPolicy solo lee estos datos: no consulta nada.
 */
final readonly class BinCandidate
{
    public function __construct(
        public string $locationId,
        public string $code,
        public string $pathLabel,
        public ?float $distanceToExit,
        public ?float $remainingWeightKg,
        public ?float $remainingVolumeM3,
        public bool $alreadyStocksSku,
    ) {}
}
