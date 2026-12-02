<?php

declare(strict_types=1);

namespace Logistics\Service\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se canceló la orden de servicio (no se ejecuta). El motivo queda registrado para auditoría.
 */
final readonly class ServiceOrderCancelled extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $reason,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'service.service_order_cancelled';
    }

    public function payload(): array
    {
        return [
            'reason' => $this->reason,
        ];
    }
}
