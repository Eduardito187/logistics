<?php

declare(strict_types=1);

namespace Logistics\Execution\Application\Command\UnskipRouteStop;

use Logistics\Shared\Application\Command\Command;

/**
 * El chofer RETOMA una parada que había saltado: la devuelve a Pending. Idempotente: si ya estaba
 * pendiente, no-op. Emite execution.route_stop_unskipped.
 */
final readonly class UnskipRouteStop implements Command
{
    public function __construct(
        public string $shipmentId,
        public string $occurredAt,
    ) {}
}
