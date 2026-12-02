<?php

declare(strict_types=1);

namespace Logistics\Service\Application\Command\CancelServiceOrder;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de cancelar una orden de servicio (no se ejecuta).
 */
final readonly class CancelServiceOrder implements Command
{
    public function __construct(
        public string $serviceOrderId,
        public string $reason,
    ) {}
}
