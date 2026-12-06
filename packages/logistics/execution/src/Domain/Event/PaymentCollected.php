<?php

declare(strict_types=1);

namespace Logistics\Execution\Domain\Event;

use DateTimeImmutable;
use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se cobró en destino (COD): el cliente pagó al recibir el pedido, junto con la prueba de entrega. De acá
 * se alimentan tesorería (conciliación de caja del chofer) y la liquidación del transportista.
 *
 * `order_reference` y `carrier_id` pueden ir null: la entrega no los conoce (referencia por id de envío) y
 * el consumidor los resuelve. `collected_by_user_id` / `collected_by_device_id` salen del dispositivo que
 * registró el POD; `fulfillment_mode`, de la entrega.
 */
final readonly class PaymentCollected extends BaseDomainEvent
{
    public function __construct(
        string $deliveryId,
        public string $shipmentId,
        public ?string $orderReference,
        public string $method,
        public int $amountCents,
        public string $currency,
        public string $collectedByUserId,
        public string $collectedByDeviceId,
        public string $fulfillmentMode,
        public ?string $carrierId,
        DateTimeImmutable $occurredAt,
    ) {
        parent::__construct($deliveryId, null, $occurredAt);
    }

    public function eventName(): string
    {
        return 'execution.payment_collected';
    }

    public function payload(): array
    {
        return [
            'delivery_id' => $this->aggregateId,
            'shipment_id' => $this->shipmentId,
            'order_reference' => $this->orderReference,
            'method' => $this->method,
            'amount_cents' => $this->amountCents,
            'currency' => $this->currency,
            'collected_by_user_id' => $this->collectedByUserId,
            'collected_by_device_id' => $this->collectedByDeviceId,
            'fulfillment_mode' => $this->fulfillmentMode,
            'carrier_id' => $this->carrierId,
            'occurred_at' => $this->occurredAt->format(DATE_ATOM),
        ];
    }
}
