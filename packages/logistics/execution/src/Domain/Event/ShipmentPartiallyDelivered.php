<?php

declare(strict_types=1);

namespace Logistics\Execution\Domain\Event;

use DateTimeImmutable;
use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se entregaron ALGUNOS bultos del envío; quedan pendientes para re-entrega. No es terminal:
 * la entrega sigue abierta para recibir más PODs hasta completar todos los bultos.
 */
final readonly class ShipmentPartiallyDelivered extends BaseDomainEvent
{
    /**
     * @param list<string> $deliveredUnitIds bultos entregados en ESTE lote
     * @param list<string> $allDeliveredIds  acumulado de TODOS los bultos ya entregados (incluye este lote)
     * @param list<string> $evidenceIds      evidencias vinculadas al lote
     */
    public function __construct(
        string $deliveryId,
        public string $shipmentId,
        public string $confirmation,
        public ?string $photoUrl,
        DateTimeImmutable $occurredAt,
        public array $deliveredUnitIds = [],
        public array $allDeliveredIds = [],
        public int $totalUnits = 0,
        public array $evidenceIds = [],
    ) {
        parent::__construct($deliveryId, null, $occurredAt);
    }

    public function eventName(): string
    {
        return 'execution.shipment_partially_delivered';
    }

    public function payload(): array
    {
        return [
            'delivery_id' => $this->aggregateId,
            'shipment_id' => $this->shipmentId,
            'confirmation' => $this->confirmation,
            'photo_url' => $this->photoUrl,
            'occurred_at' => $this->occurredAt->format(DATE_ATOM),
            'delivered_unit_ids' => $this->deliveredUnitIds,
            'all_delivered_ids' => $this->allDeliveredIds,
            'units_delivered_now' => count($this->deliveredUnitIds),
            'units_delivered_total' => count($this->allDeliveredIds),
            'total_units' => $this->totalUnits,
            'evidence_ids' => $this->evidenceIds,
        ];
    }
}
