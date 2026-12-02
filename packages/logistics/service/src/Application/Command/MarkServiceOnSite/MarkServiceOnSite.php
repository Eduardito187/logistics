<?php

declare(strict_types=1);

namespace Logistics\Service\Application\Command\MarkServiceOnSite;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de marcar que el técnico llegó al sitio de la orden de servicio.
 */
final readonly class MarkServiceOnSite implements Command
{
    public function __construct(
        public string $serviceOrderId,
    ) {}
}
