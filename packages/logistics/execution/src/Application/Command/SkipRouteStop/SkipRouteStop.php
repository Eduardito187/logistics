<?php

declare(strict_types=1);

namespace Logistics\Execution\Application\Command\SkipRouteStop;

use Logistics\Shared\Application\Command\Command;

/**
 * El chofer SALTA una parada (vuelve más tarde). La parada pasa a Skipped sin fallarla. Idempotente:
 * si ya estaba saltada, no-op. Emite execution.route_stop_skipped para que tracking/notificaciones
 * reaccionen.
 */
final readonly class SkipRouteStop implements Command
{
    public function __construct(
        public string $shipmentId,
        public string $occurredAt,
        public ?string $reason = null,
    ) {}
}
