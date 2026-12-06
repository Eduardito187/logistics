<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * La orden de abastecimiento se APROBÓ: queda autorizada a moverse del nodo origen al destino. Evento PIN:
 * lo consume `shipments` por el outbox (reactor escrito por el coordinador) para despachar `ReceiveShipment`
 * con `OrderSource::Transfer` origen→destino, creando el envío de transferencia.
 *
 * El contrato del payload debe mantenerse EXACTO:
 * `{"supply_order_id","reference","origin_node_id","destination_node_id","lines":[{"sku","quantity"}]}`.
 */
final readonly class SupplyOrderApproved extends BaseDomainEvent
{
    /**
     * @param list<array{sku: string, quantity: int}> $lines
     */
    public function __construct(
        string $aggregateId,
        public string $reference,
        public string $originNodeId,
        public string $destinationNodeId,
        public array $lines,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'replenishment.supply_order_approved';
    }

    public function payload(): array
    {
        return [
            'supply_order_id' => $this->aggregateId,
            'reference' => $this->reference,
            'origin_node_id' => $this->originNodeId,
            'destination_node_id' => $this->destinationNodeId,
            'lines' => $this->lines,
        ];
    }
}
