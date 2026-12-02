<?php

declare(strict_types=1);

namespace Logistics\Fleet\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se levantó la dedicación de un vehículo a un cliente corporativo (OLA 1.2, D6): vuelve a ser un camión
 * de uso general y el planificador puede asignarle envíos de cualquier cliente. Conserva el id del cliente
 * anterior para dejar rastro de a quién estaba dedicado.
 */
final readonly class VehicleDedicationCleared extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $previousCustomerId,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'fleet.vehicle_dedication_cleared';
    }

    public function payload(): array
    {
        return ['previous_customer_id' => $this->previousCustomerId];
    }
}
