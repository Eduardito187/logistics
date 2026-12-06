<?php

declare(strict_types=1);

namespace Logistics\Carriers\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se registró un COD (contra entrega) cobrado por el transportista contra una liquidación.
 *
 * Es un hecho INFORMATIVO/para netear: acumula lo cobrado por el tercerizado sin tocar el monto adeudado
 * declarado ni el estado de la liquidación. Lleva el `delivery_id` que lo originó (la clave con la que el
 * comando deduplica, para que una reentrega del outbox no sume dos veces).
 */
final readonly class CodCollectedRecorded extends BaseDomainEvent
{
    public function __construct(
        string $aggregateId,
        public int $amountCents,
        public string $currency,
        public string $deliveryId,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'carriers.cod_collected_recorded';
    }

    public function payload(): array
    {
        return [
            'amount_cents' => $this->amountCents,
            'currency' => $this->currency,
            'delivery_id' => $this->deliveryId,
        ];
    }
}
