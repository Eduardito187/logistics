<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\SetLocationGeometry;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de asignar (o reasignar) la geometría espacial de una ubicación (OLA VI, F11.1): posición
 * (x, y, z) y tamaño del bin (w, d, h) en METROS, más la capacidad opcional (peso y volumen máximos). Lo
 * consume el gemelo 3D del admin y el slotting.
 */
final readonly class SetLocationGeometry implements Command
{
    public function __construct(
        public string $locationId,
        public float $x,
        public float $y,
        public float $z,
        public float $w,
        public float $d,
        public float $h,
        public ?float $maxWeightKg = null,
        public ?float $maxVolumeM3 = null,
    ) {}
}
