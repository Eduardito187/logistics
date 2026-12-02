<?php

declare(strict_types=1);

namespace Logistics\Carriers\Application\Command\ScheduleCarrierTrip;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de la oficina de programar un viaje para un transportista (corredor + fecha + carga inicial).
 *
 * `tripId` es opcional: quien despacha puede fijarlo (UUID v7) para conocer el id sin releer; si no, lo
 * genera el repositorio.
 *
 * `destinationMunicipality` y `shiftId` son OPCIONALES y ADITIVOS (OLA 2.3): si vienen, la programación se
 * valida contra el turno del transportista para ese municipio (fail-open si no hay turnos configurados).
 */
final readonly class ScheduleCarrierTrip implements Command
{
    /**
     * @param list<string> $shipmentIds
     */
    public function __construct(
        public string $carrierId,
        public string $corridorFrom,
        public string $corridorTo,
        public string $scheduledAt,
        public ?string $reference = null,
        public array $shipmentIds = [],
        public ?string $tripId = null,
        public ?string $destinationMunicipality = null,
        public ?string $shiftId = null,
    ) {}
}
