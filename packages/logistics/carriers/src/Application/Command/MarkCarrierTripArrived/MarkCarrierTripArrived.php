<?php

declare(strict_types=1);

namespace Logistics\Carriers\Application\Command\MarkCarrierTripArrived;

use DateTimeImmutable;
use Logistics\Shared\Application\Command\Command;

/**
 * Intención del tercerizado (u oficina) de marcar que el viaje llegó a la ciudad destino (hito de
 * coordinación, OLA 2.2). No cierra el viaje. Idempotente: repetirlo sobre un viaje ya marcado no cambia
 * nada ni publica evento.
 */
final readonly class MarkCarrierTripArrived implements Command
{
    public function __construct(
        public string $tripId,
        public ?string $destinationMunicipality,
        public DateTimeImmutable $arrivedAt,
        public string $actorId,
    ) {}
}
