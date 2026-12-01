<?php

declare(strict_types=1);

namespace Logistics\Execution\Domain\Event;

use DateTimeImmutable;
use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se resolvió la salida de una entrega fallida: reprogramar, reintentar hoy, o devolver al almacén.
 * La entrega SIGUE en Failed (es un hecho inmutable); lo que cambia es el DESTINO del envío.
 *
 * Los contextos de tracking, shipments y notifications reaccionan según la resolución:
 *  - RESCHEDULED  → shipments reprograma la fecha de entrega
 *  - RETRY_TODAY  → execution abre un nuevo intento para la misma jornada
 *  - RETURN_TO_WAREHOUSE → tracking refleja "retornando al almacén" y recepción espera el reingreso
 */
final readonly class DeliveryFailureResolved extends BaseDomainEvent
{
    public function __construct(
        string $deliveryId,
        public string $shipmentId,
        public string $resolution,
        public string $failureReason,
        public ?string $targetDate,
        public ?string $resolvedBy,
        DateTimeImmutable $occurredAt,
    ) {
        parent::__construct($deliveryId, null, $occurredAt);
    }

    public function eventName(): string
    {
        return 'execution.delivery_failure_resolved';
    }

    public function payload(): array
    {
        return [
            'delivery_id' => $this->aggregateId,
            'shipment_id' => $this->shipmentId,
            'resolution' => $this->resolution,
            'failure_reason' => $this->failureReason,
            'target_date' => $this->targetDate,
            'resolved_by' => $this->resolvedBy,
        ];
    }
}
