<?php

declare(strict_types=1);

namespace Logistics\Service\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * El técnico llegó al sitio y empezó a atender la orden de servicio (scheduled/rescheduled → on_site).
 */
final readonly class ServiceOrderMarkedOnSite extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $technicianId,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'service.service_order_marked_on_site';
    }

    public function payload(): array
    {
        return [
            'technician_id' => $this->technicianId,
        ];
    }
}
