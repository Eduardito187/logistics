<?php

declare(strict_types=1);

namespace Logistics\Carriers\Application\Command\RecordCarrierShipmentDelivery;

use DateTimeImmutable;
use Logistics\Shared\Application\Command\Command;

/**
 * Intención del tercerizado (usuario transportadora, u oficina) de registrar la entrega de UN envío de la
 * carga del viaje con su prueba (foto + hora). NO cierra el viaje entero (OLA 2.1). Idempotente por
 * (tripId, shipmentId): repetir no duplica la entrega ni el evento.
 */
final readonly class RecordCarrierShipmentDelivery implements Command
{
    public function __construct(
        public string $tripId,
        public string $shipmentId,
        public ?string $evidencePhotoUrl,
        public ?string $evidenceId,
        public DateTimeImmutable $deliveredAt,
        public string $actorId,
    ) {}
}
