<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\Command\ChangeServiceLevel;

use Logistics\Shared\Application\Command\Command;

/**
 * Cambia el NIVEL DE SERVICIO de un envío (standard | express | same_day) y, opcionalmente, su SLA en
 * minutos. El nivel se valida en el dominio (ServiceLevel); `slaMinutes` null deja que el default por
 * nivel se derive aguas abajo.
 */
final readonly class ChangeServiceLevel implements Command
{
    public function __construct(
        public string $shipmentId,
        public string $serviceLevel,
        public ?int $slaMinutes = null,
    ) {}
}
