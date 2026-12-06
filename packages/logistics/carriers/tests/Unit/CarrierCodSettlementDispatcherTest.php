<?php

declare(strict_types=1);

use Logistics\Carriers\Application\Command\RecordCarrierCodCollected\RecordCarrierCodCollected;
use Logistics\Carriers\Application\Contract\CarrierShipmentLocator;
use Logistics\Carriers\Application\ReadModel\CarrierShipmentLocation;
use Logistics\Carriers\Domain\Exception\CarriersException;
use Logistics\Carriers\Infrastructure\Dispatch\CarrierCodSettlementDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\Event\DomainEvent;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Psr\Log\NullLogger;

/*
| Puente execution → carriers (OLA IV): el COD que el tercerizado cobró en una entrega se registra contra
| su liquidación del período. Adaptador de Infrastructure PHP puro: se ejercita con un CommandBus que
| captura lo despachado y un lector de envío en memoria; no toca la base.
*/

/** CommandBus que captura los comandos despachados; opcionalmente lanza para probar la tolerancia. */
function codBus(bool $throws = false): CommandBus
{
    return new class($throws) implements CommandBus
    {
        /** @var list<Command> */
        public array $dispatched = [];

        public function __construct(private readonly bool $throws) {}

        public function dispatch(Command $command): void
        {
            $this->dispatched[] = $command;

            if ($this->throws) {
                // Error de regla de negocio (p. ej. moneda distinta): el dispatcher lo tolera.
                throw CarriersException::because('simula una regla de negocio incumplida al registrar el COD');
            }
        }
    };
}

/** Lector que devuelve una ubicación fija (o null) para cualquier envío. */
function codLocator(?CarrierShipmentLocation $location): CarrierShipmentLocator
{
    return new class($location) implements CarrierShipmentLocator
    {
        public function __construct(private readonly ?CarrierShipmentLocation $location) {}

        public function locate(string $shipmentId): ?CarrierShipmentLocation
        {
            return $this->location;
        }
    };
}

/**
 * Envuelve un evento de ejecución (PIN payment_collected) en un OutboxMessage, como lo recibe el relay.
 *
 * @param array<string, mixed> $payload
 */
function codOutbox(string $eventName, array $payload): OutboxMessage
{
    $event = new readonly class($eventName, $payload) implements DomainEvent
    {
        /** @param array<string, mixed> $payload */
        public function __construct(private string $name, private array $payload) {}

        public function eventId(): Uuid
        {
            return Uuid::generate();
        }

        public function aggregateId(): string
        {
            return 'delivery-agg';
        }

        public function eventName(): string
        {
            return $this->name;
        }

        public function occurredAt(): DateTimeImmutable
        {
            return new DateTimeImmutable('2026-10-18T10:00:00+00:00');
        }

        /** @return array<string, mixed> */
        public function payload(): array
        {
            return $this->payload;
        }
    };

    return OutboxMessage::fromDomainEvent($event, 'execution.delivery', new DateTimeImmutable('2026-10-18T10:00:00+00:00'));
}

/**
 * Payload del contrato PIN execution.payment_collected (carrier_id null por defecto: execution no lo conoce).
 *
 * @param  array<string, mixed> $overrides
 * @return array<string, mixed>
 */
function codPayload(array $overrides = []): array
{
    return array_merge([
        'delivery_id' => 'delivery-1',
        'shipment_id' => 'shipment-1',
        'order_reference' => '900123',
        'method' => 'cash',
        'amount_cents' => 50_000,
        'currency' => 'BOB',
        'collected_by_user_id' => 7,
        'collected_by_device_id' => 'dev-1',
        'fulfillment_mode' => 'third_party',
        'carrier_id' => null,
        'occurred_at' => '2026-10-18T10:00:00+00:00',
    ], $overrides);
}

it('registra el COD resolviendo el transportista del envío (carrier_id null en el payload)', function (): void {
    $bus = codBus();
    $dispatcher = new CarrierCodSettlementDispatcher(
        $bus,
        codLocator(new CarrierShipmentLocation('carrier-9', 'cd-scz', 'cd-lpz')),
        new NullLogger,
    );

    $dispatcher->dispatch(codOutbox('execution.payment_collected', codPayload()));

    expect($bus->dispatched)->toHaveCount(1)
        ->and($bus->dispatched[0])->toBeInstanceOf(RecordCarrierCodCollected::class);

    $command = $bus->dispatched[0];
    assert($command instanceof RecordCarrierCodCollected);
    expect($command->carrierId)->toBe('carrier-9')
        ->and($command->period)->toBe('2026-10')
        ->and($command->deliveryId)->toBe('delivery-1')
        ->and($command->amountCents)->toBe(50_000)
        ->and($command->currency)->toBe('BOB')
        ->and($command->corridorFrom)->toBe('cd-scz')
        ->and($command->corridorTo)->toBe('cd-lpz');
});

it('usa el carrier_id del payload cuando viene y no consulta el envío', function (): void {
    $bus = codBus();
    // Lector que fallaría si lo llamaran (location null): como el payload trae carrier_id, no se usa.
    $dispatcher = new CarrierCodSettlementDispatcher($bus, codLocator(null), new NullLogger);

    $dispatcher->dispatch(codOutbox('execution.payment_collected', codPayload(['carrier_id' => 'carrier-direct'])));

    expect($bus->dispatched)->toHaveCount(1);
    $command = $bus->dispatched[0];
    assert($command instanceof RecordCarrierCodCollected);
    expect($command->carrierId)->toBe('carrier-direct');
});

it('ignora el flujo de flota propia (fulfillment_mode distinto de third_party)', function (): void {
    $bus = codBus();
    $dispatcher = new CarrierCodSettlementDispatcher(
        $bus,
        codLocator(new CarrierShipmentLocation('carrier-9', 'a', 'b')),
        new NullLogger,
    );

    $dispatcher->dispatch(codOutbox('execution.payment_collected', codPayload(['fulfillment_mode' => 'own_fleet'])));

    expect($bus->dispatched)->toBe([]);
});

it('ignora eventos que no son execution.payment_collected', function (): void {
    $bus = codBus();
    $dispatcher = new CarrierCodSettlementDispatcher(
        $bus,
        codLocator(new CarrierShipmentLocation('carrier-9', 'a', 'b')),
        new NullLogger,
    );

    $dispatcher->dispatch(codOutbox('execution.shipment_delivered', codPayload()));

    expect($bus->dispatched)->toBe([]);
});

it('no-op tolerante si no se puede resolver el transportista del envío', function (): void {
    $bus = codBus();
    $dispatcher = new CarrierCodSettlementDispatcher($bus, codLocator(null), new NullLogger);

    $dispatcher->dispatch(codOutbox('execution.payment_collected', codPayload()));

    expect($bus->dispatched)->toBe([]);
});

it('ignora un COD sin monto positivo', function (): void {
    $bus = codBus();
    $dispatcher = new CarrierCodSettlementDispatcher(
        $bus,
        codLocator(new CarrierShipmentLocation('carrier-9', 'a', 'b')),
        new NullLogger,
    );

    $dispatcher->dispatch(codOutbox('execution.payment_collected', codPayload(['amount_cents' => 0])));

    expect($bus->dispatched)->toBe([]);
});

it('es tolerante: si el comando lanza, no propaga (el outbox reintenta)', function (): void {
    $bus = codBus(throws: true);
    $dispatcher = new CarrierCodSettlementDispatcher(
        $bus,
        codLocator(new CarrierShipmentLocation('carrier-9', 'a', 'b')),
        new NullLogger,
    );

    $dispatcher->dispatch(codOutbox('execution.payment_collected', codPayload()));

    // Intentó despachar; la excepción se tragó (el test no falla por excepción propagada).
    expect($bus->dispatched)->toHaveCount(1);
});
