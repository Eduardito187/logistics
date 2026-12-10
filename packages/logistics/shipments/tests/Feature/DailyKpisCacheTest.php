<?php

declare(strict_types=1);

use App\Outbox\DailyKpisCacheInvalidator;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\Store;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Domain\Event\DomainEvent;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Shipments\Application\Contract\DailyKpisReader;
use Logistics\Shipments\Application\ReadModel\DailyKpisView;
use Logistics\Shipments\Infrastructure\ReadModel\CachedDailyKpisReader;
use Logistics\Shipments\Infrastructure\ReadModel\DailyKpisCache;

/**
 * Caché de KPIs del día (frente B2 — concurrencia) e invalidación por evento del outbox.
 *
 * No toca la base: usa el store `array` en memoria (se comporta como Valkey para estas garantías) y
 * lectores EN VIVO falsos. Corre como Feature solo para tener el contenedor arriba (la degradación llama
 * a `report()`). Ver docs/roadmap-3d-y-multicliente.md (Ola B2).
 */

/** Estado mutable compartido con el lector falso: cuántas veces se resolvió y qué valor devolver. */
function dailyKpisState(): stdClass
{
    $state = new stdClass;
    $state->calls = 0;
    $state->delivered = 1;

    return $state;
}

/** Lector EN VIVO falso: cuenta las resoluciones y devuelve `delivered` del estado compartido. */
function dailyKpisFakeReader(stdClass $state): DailyKpisReader
{
    return new class($state) implements DailyKpisReader
    {
        public function __construct(private stdClass $state) {}

        public function daily(
            string $date,
            string $scope,
            ?string $nodeId = null,
            ?string $vehicleId = null,
            ?string $driverId = null,
        ): DailyKpisView {
            $this->state->calls++;

            return new DailyKpisView($date, $scope, 0, (int) $this->state->delivered, 0, 0, 0, null, null, null, null, [], 'generated');
        }
    };
}

/** Caché con store `array` real y los TTL dados. */
function dailyKpisCache(bool $enabled = true, int $ttlFresh = 15, int $ttlStale = 90): DailyKpisCache
{
    return new DailyKpisCache(new Repository(new ArrayStore), $enabled, $ttlFresh, $ttlStale);
}

/** Store que simula un Valkey caído: todas las operaciones lanzan. */
function dailyKpisThrowingStore(): Store
{
    return new class implements Store
    {
        public function get($key): mixed
        {
            throw new RuntimeException('valkey down');
        }

        public function many(array $keys): array
        {
            throw new RuntimeException('valkey down');
        }

        public function put($key, $value, $seconds): bool
        {
            throw new RuntimeException('valkey down');
        }

        public function putMany(array $values, $seconds): bool
        {
            throw new RuntimeException('valkey down');
        }

        public function increment($key, $value = 1): int | bool
        {
            throw new RuntimeException('valkey down');
        }

        public function decrement($key, $value = 1): int | bool
        {
            throw new RuntimeException('valkey down');
        }

        public function forever($key, $value): bool
        {
            throw new RuntimeException('valkey down');
        }

        public function forget($key): bool
        {
            throw new RuntimeException('valkey down');
        }

        public function flush(): bool
        {
            throw new RuntimeException('valkey down');
        }

        public function touch($key, $seconds): bool
        {
            throw new RuntimeException('valkey down');
        }

        public function getPrefix(): string
        {
            return '';
        }
    };
}

/**
 * Mensaje de outbox real con el evento y el payload dados.
 *
 * @param array<string, mixed> $payload
 */
function dailyKpisMessage(string $eventName, array $payload): OutboxMessage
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
            return 'agg-kpis-1';
        }

        public function eventName(): string
        {
            return $this->name;
        }

        public function occurredAt(): DateTimeImmutable
        {
            return new DateTimeImmutable('2031-05-10T09:00:00+00:00');
        }

        public function payload(): array
        {
            return $this->payload;
        }
    };

    return OutboxMessage::fromDomainEvent($event, 'kpis.test', new DateTimeImmutable('2031-05-10T09:00:00+00:00'));
}

it('sirve la segunda lectura del mismo alcance desde la caché, sin resolver en vivo de nuevo', function (): void {
    $state = dailyKpisState();
    $reader = new CachedDailyKpisReader(dailyKpisFakeReader($state), dailyKpisCache());

    $reader->daily('2031-05-10', 'fleet');
    $reader->daily('2031-05-10', 'fleet');

    expect($state->calls)->toBe(1);
});

it('no comparte entrada entre alcances distintos (el scope entra en la clave)', function (): void {
    $state = dailyKpisState();
    $reader = new CachedDailyKpisReader(dailyKpisFakeReader($state), dailyKpisCache());

    $reader->daily('2031-05-10', 'driver', null, null, 'driver-1');
    $reader->daily('2031-05-10', 'driver', null, null, 'driver-2');

    expect($state->calls)->toBe(2);
});

it('la invalidación por generación hace que la próxima lectura vea el dato nuevo', function (): void {
    $state = dailyKpisState();
    $cache = dailyKpisCache();
    $reader = new CachedDailyKpisReader(dailyKpisFakeReader($state), $cache);

    expect($reader->daily('2031-05-10', 'fleet')->delivered)->toBe(1)
        ->and($reader->daily('2031-05-10', 'fleet')->delivered)->toBe(1)
        ->and($state->calls)->toBe(1);

    // Cambia el mundo y se sube la generación del día: la próxima lectura recalcula.
    $state->delivered = 2;
    $cache->bump('2031-05-10');

    expect($reader->daily('2031-05-10', 'fleet')->delivered)->toBe(2)
        ->and($state->calls)->toBe(2);
});

it('con la caché deshabilitada lee en vivo en cada request', function (): void {
    $state = dailyKpisState();
    $reader = new CachedDailyKpisReader(dailyKpisFakeReader($state), dailyKpisCache(enabled: false));

    $reader->daily('2031-05-10', 'fleet');
    $reader->daily('2031-05-10', 'fleet');

    expect($state->calls)->toBe(2);
});

it('se degrada a lectura en vivo cuando el store de caché falla', function (): void {
    $state = dailyKpisState();
    $cache = new DailyKpisCache(new Repository(dailyKpisThrowingStore()), true, 15, 90);
    $reader = new CachedDailyKpisReader(dailyKpisFakeReader($state), $cache);

    expect($reader->daily('2031-05-10', 'fleet')->delivered)->toBe(1)
        ->and($state->calls)->toBe(1);
});

it('el observador invalida la caché del día del hecho cuando el evento mueve un KPI', function (): void {
    $cache = dailyKpisCache();
    $invalidator = new DailyKpisCacheInvalidator($cache);

    expect($cache->generation('2031-05-10'))->toBe(0);

    $invalidator->observe(dailyKpisMessage('execution.shipment_delivered', ['route_date' => '2031-05-10']));

    expect($cache->generation('2031-05-10'))->toBe(1);
});

it('el observador usa occurred_at cuando el hecho no trae route_date', function (): void {
    $cache = dailyKpisCache();
    $invalidator = new DailyKpisCacheInvalidator($cache);

    $invalidator->observe(dailyKpisMessage('execution.delivery_failed', ['occurred_at' => '2031-05-12T08:00:00+00:00']));

    expect($cache->generation('2031-05-12'))->toBe(1);
});

it('el observador ignora los eventos que no mueven un KPI', function (): void {
    $cache = dailyKpisCache();
    $invalidator = new DailyKpisCacheInvalidator($cache);

    $invalidator->observe(dailyKpisMessage('telemetry.vehicle_position_reported', ['route_date' => '2031-05-10']));

    expect($cache->generation('2031-05-10'))->toBe(0);
});

it('el observador nunca lanza, incluso si la caché falla', function (): void {
    $cache = new DailyKpisCache(new Repository(dailyKpisThrowingStore()), true, 15, 90);
    $invalidator = new DailyKpisCacheInvalidator($cache);

    $invalidator->observe(dailyKpisMessage('execution.shipment_delivered', ['route_date' => '2031-05-10']));
})->throwsNoExceptions();
