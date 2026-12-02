<?php

declare(strict_types=1);

namespace Logistics\Service\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se asignó (o reasignó) el técnico que atenderá la orden de servicio.
 */
final readonly class ServiceOrderTechnicianAssigned extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $technicianId,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'service.service_order_technician_assigned';
    }

    public function payload(): array
    {
        return [
            'technician_id' => $this->technicianId,
        ];
    }
}
