<?php

declare(strict_types=1);

namespace Logistics\Carriers\Infrastructure\Dispatch;

use DateTimeImmutable;
use Logistics\Carriers\Application\Command\RecordCarrierCodCollected\RecordCarrierCodCollected;
use Logistics\Carriers\Application\Contract\CarrierShipmentLocator;
use Logistics\Carriers\Domain\Exception\CarriersException;
use Logistics\Outbox\Application\Contract\MessageDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Application\Command\CommandBus;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Puente execution → carriers (OLA IV): registra el COD que el transportista cobró en una entrega contra
 * su liquidación del período.
 *
 *   execution.payment_collected (fulfillment_mode = third_party)  ──►  RecordCarrierCodCollected
 *
 * SOLO actúa en el flujo TERCERIZADO (third_party): en flota propia el dinero no lo cobra un transportista,
 * así que se ignora. El evento de origen no conoce al transportista (`carrier_id` puede venir null): se
 * resuelve el transportista (y el corredor) del envío por su viaje, vía un lector de SOLO lectura de ESTE
 * contexto (sin dependencia composer a otro package). Si no se puede resolver, loguea y no-op.
 *
 * Adaptador de INTEGRACIÓN (Infrastructure, anti-corruption): orquesta el contexto solo por su Command a
 * través del CommandBus. Es TOLERANTE: nunca lanza (el outbox reentrega at-least-once) y la idempotencia
 * por `delivery_id` la garantiza el agregado, así que una reentrega no suma dos veces.
 */
final readonly class CarrierCodSettlementDispatcher implements MessageDispatcher
{
    private const EVENT = 'execution.payment_collected';

    private const THIRD_PARTY = 'third_party';

    public function __construct(
        private CommandBus $commandBus,
        private CarrierShipmentLocator $locator,
        private LoggerInterface $logger,
    ) {}

    public function dispatch(OutboxMessage $message): void
    {
        if ($message->eventName() !== self::EVENT) {
            return;
        }

        $payload = $message->payload();

        // Solo el flujo tercerizado: en flota propia no hay transportista que rinda el COD.
        if (strtolower(trim($this->string($payload, 'fulfillment_mode') ?? '')) !== self::THIRD_PARTY) {
            return;
        }

        $amountCents = $this->int($payload, 'amount_cents');
        $currency = $this->string($payload, 'currency');
        $deliveryId = $this->string($payload, 'delivery_id');
        $shipmentId = $this->string($payload, 'shipment_id');

        if ($amountCents === null || $amountCents <= 0 || $currency === null || $deliveryId === null) {
            return;
        }

        // El transportista: del payload si viene; si no (lo habitual, execution no lo conoce), del envío.
        $carrierId = $this->string($payload, 'carrier_id');
        $corridorFrom = '';
        $corridorTo = '';

        if ($carrierId === null && $shipmentId !== null) {
            $location = $this->locator->locate($shipmentId);
            if ($location !== null) {
                $carrierId = $location->carrierId;
                $corridorFrom = $location->corridorFrom;
                $corridorTo = $location->corridorTo;
            }
        }

        if ($carrierId === null || trim($carrierId) === '') {
            // No se pudo resolver el transportista del envío: no-op tolerante (el COD no se pierde si el
            // envío se liga a un viaje después; el barrido/reconciliación puede recuperarlo).
            $this->logger->warning('carriers: COD cobrado sin transportista resoluble, se omite', [
                'shipment_id' => $shipmentId,
                'delivery_id' => $deliveryId,
            ]);

            return;
        }

        try {
            $this->commandBus->dispatch(new RecordCarrierCodCollected(
                carrierId: trim($carrierId),
                period: $this->period($this->string($payload, 'occurred_at')),
                deliveryId: $deliveryId,
                amountCents: $amountCents,
                currency: $currency,
                corridorFrom: $corridorFrom,
                corridorTo: $corridorTo,
            ));
        } catch (CarriersException $e) {
            // Tolerante ante reglas de negocio (p. ej. moneda distinta a la de la liquidación del período):
            // no es motivo para tumbar el procesamiento del mensaje. Los fallos de infraestructura (DB) SÍ
            // se propagan a propósito para que el outbox reintente at-least-once (como el molde del proyecto).
            $this->logger->warning('carriers: no se pudo registrar el COD del transportista', [
                'carrier_id' => $carrierId,
                'delivery_id' => $deliveryId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Período de facturación `YYYY-MM` desde el `occurred_at` del evento; si no se puede interpretar, el mes
     * actual (la liquidación es mensual: lo importante es el período, no el día exacto).
     */
    private function period(?string $occurredAt): string
    {
        if ($occurredAt !== null && trim($occurredAt) !== '') {
            try {
                return (new DateTimeImmutable($occurredAt))->format('Y-m');
            } catch (Throwable) {
                // Cae al mes actual.
            }
        }

        return (new DateTimeImmutable)->format('Y-m');
    }

    /**
     * @param array<string, mixed> $data
     */
    private function string(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function int(array $data, string $key): ?int
    {
        $value = $data[$key] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }
}
