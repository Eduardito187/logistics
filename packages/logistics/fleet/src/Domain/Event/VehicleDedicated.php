<?php

declare(strict_types=1);

namespace Logistics\Fleet\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Un vehículo quedó DEDICADO a un cliente corporativo (OLA 1.2, D6): a partir de ahora el planificador
 * solo le asigna envíos de ese cliente. Guarda el id y el nombre legible del cliente para auditar y
 * mostrar sin reconsultar.
 */
final readonly class VehicleDedicated extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $customerId,
        public string $customerName,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'fleet.vehicle_dedicated';
    }

    public function payload(): array
    {
        return ['customer_id' => $this->customerId, 'customer_name' => $this->customerName];
    }
}
