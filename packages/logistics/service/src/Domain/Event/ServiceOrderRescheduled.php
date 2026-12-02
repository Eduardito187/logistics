<?php

declare(strict_types=1);

namespace Logistics\Service\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se reprogramó la orden de servicio a una nueva fecha/ventana (reusa el ciclo de reprogramación 0.3). El
 * motivo queda registrado para auditoría y aviso al cliente.
 */
final readonly class ServiceOrderRescheduled extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $scheduledDate,
        public string $window,
        public string $reason,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'service.service_order_rescheduled';
    }

    public function payload(): array
    {
        return [
            'scheduled_date' => $this->scheduledDate,
            'window' => $this->window,
            'reason' => $this->reason,
        ];
    }
}
