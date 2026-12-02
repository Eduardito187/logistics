<?php

declare(strict_types=1);

namespace Logistics\Carriers\Application\Command\SetCarrierServiceShift;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de la oficina de configurar que un transportista atiende un turno (catálogo de capacity, scope
 * 'carrier') en un municipio destino (OLA 2.3). Idempotente: repetir el mismo trío no duplica.
 */
final readonly class SetCarrierServiceShift implements Command
{
    public function __construct(
        public string $carrierId,
        public string $municipality,
        public string $shiftId,
    ) {}
}
