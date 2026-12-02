<?php

declare(strict_types=1);

namespace Logistics\Service\Application\Command\RescheduleServiceOrder;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de reprogramar una orden de servicio a una nueva fecha/ventana (reusa el ciclo 0.3).
 */
final readonly class RescheduleServiceOrder implements Command
{
    public function __construct(
        public string $serviceOrderId,
        public string $scheduledDate,
        public string $window,
        public string $reason,
    ) {}
}
