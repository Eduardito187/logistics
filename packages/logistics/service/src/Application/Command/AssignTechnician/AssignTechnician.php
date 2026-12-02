<?php

declare(strict_types=1);

namespace Logistics\Service\Application\Command\AssignTechnician;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de asignar (o reasignar) el técnico de una orden de servicio.
 */
final readonly class AssignTechnician implements Command
{
    public function __construct(
        public string $serviceOrderId,
        public string $technicianId,
    ) {}
}
