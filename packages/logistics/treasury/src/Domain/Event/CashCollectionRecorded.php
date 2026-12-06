<?php

declare(strict_types=1);

namespace Logistics\Treasury\Domain\Event;

use DateTimeImmutable;
use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se registró un cobro (COD) en la sesión de caja de un actor: una entrega cobrada entra al acumulado de
 * la jornada. Idempotente por `delivery_id` (el agregado descarta el cobro repetido antes de grabar el
 * evento). Hecho interno de tesorería.
 */
final readonly class CashCollectionRecorded extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public string $actorId,
        public string $sessionDate,
        public string $deliveryId,
        public ?string $shipmentId,
        public string $method,
        public int $amountCents,
        public string $currency,
        DateTimeImmutable $occurredAt,
    ) {
        parent::__construct($aggregateId, null, $occurredAt);
    }

    public function eventName(): string
    {
        return 'treasury.cash_collection_recorded';
    }

    /**
     * @return array{cash_session_id: string, actor_id: string, session_date: string, delivery_id: string, shipment_id: ?string, method: string, amount_cents: int, currency: string, occurred_at: string}
     */
    public function payload(): array
    {
        return [
            'cash_session_id' => $this->aggregateId,
            'actor_id' => $this->actorId,
            'session_date' => $this->sessionDate,
            'delivery_id' => $this->deliveryId,
            'shipment_id' => $this->shipmentId,
            'method' => $this->method,
            'amount_cents' => $this->amountCents,
            'currency' => $this->currency,
            'occurred_at' => $this->occurredAt->format(DATE_ATOM),
        ];
    }
}
