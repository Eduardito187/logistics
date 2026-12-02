<?php

declare(strict_types=1);

namespace Logistics\Service\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se agendó una orden de servicio técnico: tipo, cliente, dirección, origen opcional (pedido/envío del que
 * nace), técnico asignado (opcional) y la agenda (fecha + ventana). Nace en estado `scheduled`.
 */
final readonly class ServiceOrderCreated extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $code,
        public string $type,
        public string $customerName,
        public ?string $customerId,
        public string $address,
        public ?string $originKind,
        public ?string $originReference,
        public ?string $technicianId,
        public string $scheduledDate,
        public string $window,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'service.service_order_created';
    }

    public function payload(): array
    {
        return [
            'code' => $this->code,
            'type' => $this->type,
            'customer_name' => $this->customerName,
            'customer_id' => $this->customerId,
            'address' => $this->address,
            'origin_kind' => $this->originKind,
            'origin_reference' => $this->originReference,
            'technician_id' => $this->technicianId,
            'scheduled_date' => $this->scheduledDate,
            'window' => $this->window,
        ];
    }
}
