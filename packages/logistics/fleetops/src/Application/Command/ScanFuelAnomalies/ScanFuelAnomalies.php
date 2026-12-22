<?php

declare(strict_types=1);

namespace Logistics\FleetOps\Application\Command\ScanFuelAnomalies;

use Logistics\Shared\Application\Command\Command;

/**
 * Dispara el barrido DETECTIVE de anomalías de combustible (C4) sobre todos los vehículos. `referenceDate`
 * (ISO-8601) fija el "hoy" del barrido en pruebas; en producción se usa el reloj. Los umbrales/ventana por
 * defecto salen de config; se pueden sobrescribir por comando. No ajusta nada: solo detecta y avisa.
 */
final readonly class ScanFuelAnomalies implements Command
{
    public function __construct(
        public ?string $referenceDate = null,
        public ?float $zThreshold = null,
        public ?float $minGapHours = null,
        public ?int $maxOdometerJumpKm = null,
        public ?int $sinceDays = null,
    ) {}
}
