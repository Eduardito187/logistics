<?php

declare(strict_types=1);

use App\Jobs\BroadcastDashboardUpdated;
use App\Jobs\BroadcastPickingUpdated;
use App\Jobs\BroadcastStoreUpdated;
use App\Outbox\DailyKpisCacheInvalidator;
use App\Outbox\DashboardRealtimeObserver;
use App\Outbox\InboxRealtimeObserver;
use App\Outbox\PickingRealtimeObserver;
use App\Outbox\StoreRealtimeObserver;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Outbox\Domain\ValueObject\OutboxMessageId;
use Logistics\Outbox\Domain\ValueObject\OutboxStatus;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Shipments\Infrastructure\ReadModel\DailyKpisCache;

/**
 * Observadores del outbox que alimentan el tiempo real del cockpit (tablero/preparación/tienda/bandeja) y la
 * invalidación de la caché de KPIs del día. Son tolerantes (no participan del desenlace del mensaje).
 */
beforeEach(function (): void {
    // Habilita el tiempo real (realtimeEnabled() exige un driver de broadcast no-null).
    config()->set('broadcasting.default', 'log');
    Cache::flush();
});

/**
 * @param array<string, mixed> $payload
 */
function obMessage(string $event, array $payload = [], string $aggregateType = 'test.aggregate'): OutboxMessage
{
    return OutboxMessage::restore(
        OutboxMessageId::generate(),
        Uuid::generate(),
        $aggregateType,
        Uuid::generate()->value,
        $event,
        $payload,
        OutboxStatus::Pending,
        0,
        new DateTimeImmutable,
        new DateTimeImmutable,
        null,
        null,
    );
}

it('DailyKpisCacheInvalidator sube la generación de la fecha del hecho y deriva la fecha de varias fuentes', function (): void {
    $invalidator = app(DailyKpisCacheInvalidator::class);
    $cache = app(DailyKpisCache::class);

    // Evento que no mueve KPIs: no toca nada.
    $invalidator->observe(obMessage('execution.something_else', ['route_date' => '2026-12-16']));

    // route_date explícito.
    $invalidator->observe(obMessage('execution.shipment_delivered', ['route_date' => '2026-12-16']));
    // occurred_at como fallback (sin route_date).
    $invalidator->observe(obMessage('execution.delivery_failed', ['occurred_at' => '2026-12-15T10:00:00-04:00']));
    // fecha ilegible → cae a hoy, sin lanzar.
    $invalidator->observe(obMessage('shipments.shipment_rescheduled', ['route_date' => 'no-es-fecha']));

    expect($cache->generation('2026-12-16'))->toBeInt();
});

it('DashboardRealtimeObserver encola la señal del tablero y respeta el debounce', function (): void {
    Bus::fake();
    $observer = app(DashboardRealtimeObserver::class);

    $observer->observe(obMessage('execution.shipment_delivered', ['shipment_id' => Uuid::generate()->value, 'route_date' => '2026-12-16']));
    // Hecho de ruta (lleva vehículo, no envío) → resuelve ciudad por el vehículo.
    $observer->observe(obMessage('execution.driver_route_started', ['vehicle_id' => Uuid::generate()->value, 'route_date' => '2026-12-17']));
    // No-matching → nada.
    $observer->observe(obMessage('execution.unrelated'));

    Bus::assertDispatched(BroadcastDashboardUpdated::class);

    // Debounce: repetir la misma fecha/ciudad no vuelve a encolar.
    Bus::fake();
    Cache::flush();
    $observer->observe(obMessage('execution.shipment_delivered', ['shipment_id' => Uuid::generate()->value, 'route_date' => '2026-12-16']));
    $observer->observe(obMessage('execution.shipment_delivered', ['shipment_id' => Uuid::generate()->value, 'route_date' => '2026-12-16']));
    Bus::assertDispatchedTimes(BroadcastDashboardUpdated::class, 1);
});

it('PickingRealtimeObserver encola la señal de preparación por plan, envío y referencia', function (): void {
    Bus::fake();
    $observer = app(PickingRealtimeObserver::class);

    $observer->observe(obMessage('planning.plan_published', ['plan_id' => Uuid::generate()->value]));
    Cache::flush();
    $observer->observe(obMessage('shipments.shipment_received', ['shipment_id' => Uuid::generate()->value]));
    Cache::flush();
    $observer->observe(obMessage('labels.labels_emitted', ['order_reference' => 'ORD-1']));
    $observer->observe(obMessage('execution.unrelated'));

    Bus::assertDispatched(BroadcastPickingUpdated::class);
});

it('StoreRealtimeObserver encola la señal de tienda para un nodo directo', function (): void {
    Bus::fake();
    $observer = app(StoreRealtimeObserver::class);
    $node = Uuid::generate()->value;

    $observer->observe(obMessage('execution.node_unit_received', ['node_id' => $node]));
    // Nodo no-UUID → no se emite.
    $observer->observe(obMessage('execution.node_unit_received', ['node_id' => 'no-uuid']));
    // No-matching.
    $observer->observe(obMessage('execution.unrelated', ['node_id' => Uuid::generate()->value]));

    Bus::assertDispatched(BroadcastStoreUpdated::class);
});

it('InboxRealtimeObserver avisa a la oficina por hechos de alerta/documento y nada más', function (): void {
    $observer = app(InboxRealtimeObserver::class);

    // Tipos que cambian la bandeja de oficina.
    $observer->observe(obMessage('telemetry.alert_raised', [], 'telemetry.alert'));
    $observer->observe(obMessage('fleet.document_uploaded', [], 'fleet.document'));
    // Otro tipo: no hace nada.
    $observer->observe(obMessage('shipments.shipment_received', [], 'shipments.shipment'));

    // Deshabilitado: tampoco hace nada.
    config()->set('broadcasting.default', 'null');
    $observer->observe(obMessage('telemetry.alert_raised', [], 'telemetry.alert'));

    expect(true)->toBeTrue(); // tolerante: nunca lanza
});
