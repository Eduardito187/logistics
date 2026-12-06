<?php

declare(strict_types=1);

use Illuminate\Config\Repository as ConfigRepository;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Outbox\Domain\Contract\OutboxStore;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Promise\Application\Command\ReserveDeliveryDate\ReserveDeliveryDate;
use Logistics\Promise\Application\Command\ReserveDeliveryDate\ReserveDeliveryDateHandler;
use Logistics\Promise\Domain\Contract\MunicipalityDispatchCalendar;
use Logistics\Promise\Domain\Contract\MunicipalityDispatchGate;
use Logistics\Promise\Domain\Contract\MunicipalityResolver;
use Logistics\Promise\Domain\Contract\MunicipalitySlotReserver;
use Logistics\Promise\Domain\Contract\OrderDeliverySlotGateway;
use Logistics\Promise\Domain\Contract\ShipmentLocator;
use Logistics\Promise\Domain\Contract\ZoneDispatchCalendar;
use Logistics\Promise\Domain\Contract\ZoneResolver;
use Logistics\Promise\Domain\Contract\ZoneSlotReserver;
use Logistics\Promise\Domain\Exception\PromiseException;
use Logistics\Promise\Domain\Service\CustomerLocationResolver;
use Logistics\Promise\Domain\Service\CustomerZoneResolver;
use Logistics\Promise\Domain\Service\WindowSelector;
use Logistics\Promise\Domain\ValueObject\DeliverySlot;
use Logistics\Promise\Domain\ValueObject\SlotCapacity;
use Logistics\Shared\Domain\Clock\Clock;

/*
| Módulo 1 — Reserva por fecha (el cliente solo elige el día; el sistema asigna la ventana). Prueban que:
|  - elige la ventana, consume cupo, fija la franja y emite promise.delivery_window_assigned;
|  - es idempotente por (envío, fecha);
|  - reprograma de día liberando el cupo del día anterior;
|  - rechaza día no despachable (422) y "sin ventana" cuando no hay cupo factible;
|  - honra la preferencia horaria del cliente.
*/

const RDD_SHIPMENT = '0192f0a0-0000-7000-8000-0000000000dd';

/** Resolver de municipio falso. */
function rddResolver(?string $municipalityId): MunicipalityResolver
{
    return new class($municipalityId) implements MunicipalityResolver
    {
        public function __construct(private readonly ?string $municipalityId) {}

        public function resolve(float $latitude, float $longitude): ?string
        {
            return $this->municipalityId;
        }
    };
}

/** Localizador de envío falso (coordenada fija). */
function rddShipmentLocator(): ShipmentLocator
{
    return new class implements ShipmentLocator
    {
        public function locate(string $shipmentId): ?array
        {
            return ['latitude' => -16.5, 'longitude' => -68.1];
        }
    };
}

/** Puerta de despacho falsa con veredicto fijo. */
function rddGate(bool $dispatchable): MunicipalityDispatchGate
{
    return new class($dispatchable) implements MunicipalityDispatchGate
    {
        public function __construct(private readonly bool $dispatchable) {}

        public function isDispatchable(?string $municipalityId, DateTimeImmutable $date): bool
        {
            return $this->dispatchable;
        }
    };
}

/**
 * Calendario de municipio falso que devuelve las franjas dadas (etiqueta => cupo).
 *
 * @param array<string, float> $slots
 */
function rddCalendar(array $slots): MunicipalityDispatchCalendar
{
    return new class($slots) implements MunicipalityDispatchCalendar
    {
        /** @param array<string, float> $slots */
        public function __construct(private readonly array $slots) {}

        public function availableSlots(string $municipalityId, DateTimeImmutable $date): array
        {
            $capacities = [];
            foreach ($this->slots as $label => $available) { // NOSONAR: FP de data-flow; el foreach inicializa label/available.
                $capacities[] = SlotCapacity::of((string) $label, $available);
            }

            return $capacities;
        }
    };
}

/** Reservador de cupo falso que registra reserve/release y responde un éxito configurable. */
function rddReserver(bool $reserveSucceeds): MunicipalitySlotReserver
{
    return new class($reserveSucceeds) implements MunicipalitySlotReserver
    {
        /** @var list<string> */
        public array $reserved = [];

        /** @var list<string> */
        public array $released = [];

        public function __construct(private readonly bool $reserveSucceeds) {}

        public function reserve(string $municipalityId, DeliverySlot $slot): bool
        {
            $this->reserved[] = $slot->toCanonical();

            return $this->reserveSucceeds;
        }

        public function release(string $municipalityId, DeliverySlot $slot): void
        {
            $this->released[] = $slot->toCanonical();
        }
    };
}

/**
 * Pasarela de envío falsa: franja vigente configurada + registro de la asignada.
 *
 * @param array{date: string, window_start: string, window_end: string}|null $current
 */
function rddOrders(?array $current): OrderDeliverySlotGateway
{
    return new class($current) implements OrderDeliverySlotGateway
    {
        /** @var list<array{order: string, date: string, start: string, end: string}> */
        public array $assigned = [];

        /** @param array{date: string, window_start: string, window_end: string}|null $current */
        public function __construct(private readonly ?array $current) {}

        public function currentSlot(string $orderId): ?array
        {
            return $this->current;
        }

        public function pendingDeliveryDate(string $orderId): ?string
        {
            return null;
        }

        public function deliveryServiceLevel(string $orderId): ?string
        {
            return null;
        }

        public function assignSlot(string $orderId, string $date, string $windowStart, string $windowEnd): void
        {
            $this->assigned[] = ['order' => $orderId, 'date' => $date, 'start' => $windowStart, 'end' => $windowEnd];
        }
    };
}

/** Resolver de zona falso: devuelve una zona fija (null = el envío no cae en ninguna zona). */
function rddZoneResolver(?string $zoneId): ZoneResolver
{
    return new class($zoneId) implements ZoneResolver
    {
        public function __construct(private readonly ?string $zoneId) {}

        public function resolve(float $latitude, float $longitude): ?string
        {
            return $this->zoneId;
        }
    };
}

/**
 * Calendario de zona falso que devuelve las franjas dadas (etiqueta => cupo). Vacío = la zona no tiene
 * cupos ese día (el handler cae entonces al eje municipio).
 *
 * @param array<string, float> $slots
 */
function rddZoneCalendar(array $slots): ZoneDispatchCalendar
{
    return new class($slots) implements ZoneDispatchCalendar
    {
        /** @param array<string, float> $slots */
        public function __construct(private readonly array $slots) {}

        public function availableSlots(string $zoneId, DateTimeImmutable $date): array
        {
            $capacities = [];
            foreach ($this->slots as $label => $available) { // NOSONAR: FP de data-flow; el foreach inicializa label/available.
                $capacities[] = SlotCapacity::of((string) $label, $available);
            }

            return $capacities;
        }
    };
}

/** Reservador de cupo de zona falso que registra reserve/release y responde un éxito configurable. */
function rddZoneReserver(bool $reserveSucceeds): ZoneSlotReserver
{
    return new class($reserveSucceeds) implements ZoneSlotReserver
    {
        /** @var list<string> */
        public array $reserved = [];

        /** @var list<string> */
        public array $released = [];

        public function __construct(private readonly bool $reserveSucceeds) {}

        public function reserve(string $zoneId, DeliverySlot $slot): bool
        {
            $this->reserved[] = $slot->toCanonical();

            return $this->reserveSucceeds;
        }

        public function release(string $zoneId, DeliverySlot $slot): void
        {
            $this->released[] = $slot->toCanonical();
        }
    };
}

/** Outbox falso que captura los eventos grabados (nombre + payload). */
function rddEvents(): RecordDomainEvents
{
    $store = new class implements OutboxStore
    {
        /** @var list<array{name: string, payload: array<string, mixed>}> */
        public array $recorded = [];

        public function append(OutboxMessage $message): void
        {
            $this->recorded[] = ['name' => $message->eventName(), 'payload' => $message->payload()];
        }

        public function pullBatch(int $limit, DateTimeImmutable $now): array
        {
            return [];
        }

        public function save(OutboxMessage $message): void {}
    };

    $clock = new class implements Clock
    {
        public function now(): DateTimeImmutable
        {
            return new DateTimeImmutable('2026-11-12 00:00:00');
        }
    };

    return new RecordDomainEvents($store, $clock);
}

/**
 * Fábrica del handler. Por defecto, SIN zona (zoneId null, calendario de zona vacío): así el flujo cae al
 * eje MUNICIPIO y todas las pruebas históricas quedan intactas. Para probar el eje zona se pasan $zoneId y
 * $zoneSlots.
 *
 * @param array<string, float> $slots
 * @param array<string, float> $zoneSlots
 */
function rddHandler(
    MunicipalityDispatchGate $gate,
    array $slots,
    MunicipalitySlotReserver $reserver,
    OrderDeliverySlotGateway $orders,
    RecordDomainEvents $events,
    ?string $municipalityId = 'muni-a',
    ?string $zoneId = null,
    array $zoneSlots = [],
    ?ZoneSlotReserver $zoneReserver = null,
): ReserveDeliveryDateHandler {
    return new ReserveDeliveryDateHandler(
        new CustomerLocationResolver(rddResolver($municipalityId), rddShipmentLocator()),
        new CustomerZoneResolver(rddZoneResolver($zoneId), rddShipmentLocator()),
        $gate,
        rddCalendar($slots),
        rddZoneCalendar($zoneSlots),
        $reserver,
        $zoneReserver ?? rddZoneReserver(true),
        $orders,
        new WindowSelector,
        $events,
        new ConfigRepository([]),
    );
}

it('elige la ventana, consume cupo y fija la franja en el envío', function (): void {
    $reserver = rddReserver(true);
    $orders = rddOrders(null);

    rddHandler(rddGate(true), ['09:00-13:00' => 5.0, '14:00-18:00' => 3.0], $reserver, $orders, rddEvents())
        ->handle(new ReserveDeliveryDate(shipmentId: RDD_SHIPMENT, date: '2026-11-20'));

    // Sin preferencia, con más cupo y más temprana, gana la franja de la mañana.
    expect($reserver->reserved)->toBe(['2026-11-20|09:00-13:00'])
        ->and($reserver->released)->toBe([])
        ->and($orders->assigned)->toBe([[
            'order' => RDD_SHIPMENT,
            'date' => '2026-11-20',
            'start' => '09:00',
            'end' => '13:00',
        ]]);
});

it('elige y emite el evento de ventana asignada', function (): void {
    $reserver = rddReserver(true);
    $orders = rddOrders(null);

    // Store observable: se captura por referencia para leer lo grabado.
    $store = new class implements OutboxStore
    {
        /** @var list<array{name: string, payload: array<string, mixed>}> */
        public array $recorded = [];

        public function append(OutboxMessage $message): void
        {
            $this->recorded[] = ['name' => $message->eventName(), 'payload' => $message->payload()];
        }

        public function pullBatch(int $limit, DateTimeImmutable $now): array
        {
            return [];
        }

        public function save(OutboxMessage $message): void {}
    };
    $clock = new class implements Clock
    {
        public function now(): DateTimeImmutable
        {
            return new DateTimeImmutable('2026-11-12 00:00:00');
        }
    };

    $handler = new ReserveDeliveryDateHandler(
        new CustomerLocationResolver(rddResolver('muni-a'), rddShipmentLocator()),
        new CustomerZoneResolver(rddZoneResolver(null), rddShipmentLocator()),
        rddGate(true),
        rddCalendar(['09:00-13:00' => 5.0]),
        rddZoneCalendar([]),
        $reserver,
        rddZoneReserver(true),
        $orders,
        new WindowSelector,
        new RecordDomainEvents($store, $clock),
        new ConfigRepository([]),
    );

    $handler->handle(new ReserveDeliveryDate(shipmentId: RDD_SHIPMENT, date: '2026-11-20'));

    expect($store->recorded)->toHaveCount(1)
        ->and($store->recorded[0]['name'])->toBe('promise.delivery_window_assigned')
        ->and($store->recorded[0]['payload']['slot_date'])->toBe('2026-11-20')
        ->and($store->recorded[0]['payload']['window_start'])->toBe('09:00')
        ->and($store->recorded[0]['payload']['window_end'])->toBe('13:00')
        ->and($store->recorded[0]['payload']['slot_source'])->toBe('auto');
});

it('honra la preferencia horaria del cliente (tarde) aunque la mañana tenga más cupo', function (): void {
    $reserver = rddReserver(true);
    $orders = rddOrders(null);

    rddHandler(rddGate(true), ['09:00-13:00' => 10.0, '14:00-18:00' => 1.0], $reserver, $orders, rddEvents())
        ->handle(new ReserveDeliveryDate(
            shipmentId: RDD_SHIPMENT,
            date: '2026-11-20',
            preference: ['kind' => 'afternoon'],
        ));

    expect($reserver->reserved)->toBe(['2026-11-20|14:00-18:00']);
});

it('es idempotente por (envío, fecha): mismo día no reconsume cupo', function (): void {
    $reserver = rddReserver(true);
    $orders = rddOrders(['date' => '2026-11-20', 'window_start' => '09:00', 'window_end' => '13:00']);

    rddHandler(rddGate(true), ['09:00-13:00' => 5.0], $reserver, $orders, rddEvents())
        ->handle(new ReserveDeliveryDate(shipmentId: RDD_SHIPMENT, date: '2026-11-20'));

    expect($reserver->reserved)->toBe([])
        ->and($reserver->released)->toBe([])
        ->and($orders->assigned)->toBe([]);
});

it('reprograma de día: libera el cupo del día anterior antes de tomar el nuevo', function (): void {
    $reserver = rddReserver(true);
    $orders = rddOrders(['date' => '2026-11-19', 'window_start' => '14:00', 'window_end' => '18:00']);

    rddHandler(rddGate(true), ['09:00-13:00' => 5.0], $reserver, $orders, rddEvents())
        ->handle(new ReserveDeliveryDate(shipmentId: RDD_SHIPMENT, date: '2026-11-20'));

    expect($reserver->released)->toBe(['2026-11-19|14:00-18:00'])
        ->and($reserver->reserved)->toBe(['2026-11-20|09:00-13:00']);
});

it('rechaza un día no despachable como day_unavailable sin consumir cupo', function (): void {
    $reserver = rddReserver(true);
    $orders = rddOrders(null);

    $call = fn () => rddHandler(rddGate(false), ['09:00-13:00' => 5.0], $reserver, $orders, rddEvents())
        ->handle(new ReserveDeliveryDate(shipmentId: RDD_SHIPMENT, date: '2026-11-20'));

    expect($call)->toThrow(PromiseException::class);
    expect($reserver->reserved)->toBe([])
        ->and($orders->assigned)->toBe([]);

    try {
        $call();
    } catch (PromiseException $exception) {
        expect($exception->kind())->toBe(PromiseException::KIND_DAY_UNAVAILABLE);
    }
});

it('rechaza "sin ventana" cuando el día es despachable pero ninguna franja tiene cupo', function (): void {
    $reserver = rddReserver(true);
    $orders = rddOrders(null);

    $call = fn () => rddHandler(rddGate(true), ['09:00-13:00' => 0.0], $reserver, $orders, rddEvents())
        ->handle(new ReserveDeliveryDate(shipmentId: RDD_SHIPMENT, date: '2026-11-20'));

    expect($call)->toThrow(PromiseException::class);
    expect($reserver->reserved)->toBe([]);

    try {
        $call();
    } catch (PromiseException $exception) {
        expect($exception->kind())->toBe(PromiseException::KIND_NO_WINDOW);
    }
});

it('falla cuando no se puede resolver el municipio del envío', function (): void {
    $reserver = rddReserver(true);

    $call = fn () => rddHandler(rddGate(true), ['09:00-13:00' => 5.0], $reserver, rddOrders(null), rddEvents(), null)
        ->handle(new ReserveDeliveryDate(shipmentId: RDD_SHIPMENT, date: '2026-11-20'));

    expect($call)->toThrow(PromiseException::class);
    expect($reserver->reserved)->toBe([]);
});

/*
| F7-zonas — Eje ZONA (alternativo al municipio). Prueban que:
|  - si el envío cae en una zona CON cupo de zona para ese día, reserva por ZONA (no toca el municipio);
|  - si la zona no tiene cupo ese día, cae al MUNICIPIO (fail-safe): el flujo histórico queda intacto.
| F6-express — Nivel de servicio. Prueban que express/same_day adelantan la ventana dentro del día.
*/

it('reserva por ZONA cuando el envío cae en una zona con cupo de zona (no toca el municipio)', function (): void {
    $municipalityReserver = rddReserver(true);
    $zoneReserver = rddZoneReserver(true);
    $orders = rddOrders(null);

    rddHandler(
        rddGate(true),
        ['09:00-13:00' => 5.0], // cupo de municipio (no debería usarse)
        $municipalityReserver,
        $orders,
        rddEvents(),
        zoneId: 'zone-a',
        zoneSlots: ['10:00-14:00' => 4.0], // cupo de ZONA para ese día
        zoneReserver: $zoneReserver,
    )->handle(new ReserveDeliveryDate(shipmentId: RDD_SHIPMENT, date: '2026-11-20'));

    expect($zoneReserver->reserved)->toBe(['2026-11-20|10:00-14:00'])
        ->and($municipalityReserver->reserved)->toBe([]) // el eje municipio no se tocó
        ->and($orders->assigned)->toBe([[
            'order' => RDD_SHIPMENT,
            'date' => '2026-11-20',
            'start' => '10:00',
            'end' => '14:00',
        ]]);
});

it('cae al MUNICIPIO (fail-safe) cuando la zona no tiene cupo de zona ese día', function (): void {
    $municipalityReserver = rddReserver(true);
    $zoneReserver = rddZoneReserver(true);
    $orders = rddOrders(null);

    rddHandler(
        rddGate(true),
        ['09:00-13:00' => 5.0], // cupo de municipio (sí debe usarse)
        $municipalityReserver,
        $orders,
        rddEvents(),
        zoneId: 'zone-a',
        zoneSlots: [], // la zona NO tiene cupo ese día
        zoneReserver: $zoneReserver,
    )->handle(new ReserveDeliveryDate(shipmentId: RDD_SHIPMENT, date: '2026-11-20'));

    expect($municipalityReserver->reserved)->toBe(['2026-11-20|09:00-13:00'])
        ->and($zoneReserver->reserved)->toBe([]); // la zona no se tocó: fallback a municipio
});

it('express adelanta la ventana a la más temprana con cupo (frente a standard, que balancea)', function (): void {
    // La tarde tiene mucho más cupo que la mañana: standard balancea hacia la tarde; express adelanta.
    $slots = ['09:00-13:00' => 1.0, '14:00-18:00' => 10.0];

    $standardReserver = rddReserver(true);
    rddHandler(rddGate(true), $slots, $standardReserver, rddOrders(null), rddEvents())
        ->handle(new ReserveDeliveryDate(shipmentId: RDD_SHIPMENT, date: '2026-11-20'));
    expect($standardReserver->reserved)->toBe(['2026-11-20|14:00-18:00']); // standard: gana la tarde (más cupo)

    $expressReserver = rddReserver(true);
    rddHandler(rddGate(true), $slots, $expressReserver, rddOrders(null), rddEvents())
        ->handle(new ReserveDeliveryDate(shipmentId: RDD_SHIPMENT, date: '2026-11-20', serviceLevel: 'express'));
    expect($expressReserver->reserved)->toBe(['2026-11-20|09:00-13:00']); // express: adelanta a la mañana
});

it('same_day toma directamente la ventana más temprana con cupo', function (): void {
    $reserver = rddReserver(true);

    rddHandler(rddGate(true), ['09:00-13:00' => 1.0, '14:00-18:00' => 10.0], $reserver, rddOrders(null), rddEvents())
        ->handle(new ReserveDeliveryDate(shipmentId: RDD_SHIPMENT, date: '2026-11-20', serviceLevel: 'same_day'));

    expect($reserver->reserved)->toBe(['2026-11-20|09:00-13:00']);
});
