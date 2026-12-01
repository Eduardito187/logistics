<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Http\Middleware\EnsureDeviceToken;
use App\Http\Middleware\EnsureVehicleCrew;
use App\Http\Middleware\IdempotentRequests;
use App\Models\User;
use Logistics\Execution\Application\Command\AssembleDailyRoute\AssembleDailyRoute;
use Logistics\Execution\Application\Command\AssembleDailyRoute\RouteStopInput;
use Logistics\Execution\Application\Command\ReorderRouteStops\ReorderRouteStops;
use Logistics\Execution\Application\Command\SkipRouteStop\SkipRouteStop;
use Logistics\Execution\Application\Command\UnskipRouteStop\UnskipRouteStop;
use Logistics\Execution\Application\Query\GetDriverRoute\GetDriverRoute;
use Logistics\Execution\Application\ReadModel\DriverRouteView;
use Logistics\Execution\Application\ReadModel\RouteStopView;
use Logistics\Execution\Domain\Exception\ExecutionException;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Saltos (skip/unskip) y reorden de paradas en la ruta del chofer (OLA 0.4), contra PostgreSQL:
 * - skip pone la parada en SKIPPED y la deja retomable;
 * - unskip la devuelve a PENDING;
 * - reorder reubica las paradas pendientes/saltadas.
 */
beforeEach(function (): void {
    $this->withoutMiddleware([EnsureDeviceToken::class, IdempotentRequests::class, EnsureVehicleCrew::class]);
    // Los endpoints skip/unskip exigen `role:chofer,supervisor,admin`: el usuario del test es chofer.
    $user = User::factory()->create();
    $user->assignRole(Role::Chofer);
    $this->actingAs($user, 'sanctum');
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

const SKIP_DATE = '2026-12-01';
const SKIP_AT = '2026-12-01T09:00:00-04:00';

/**
 * Arma una ruta de 3 paradas.
 *
 * @return array{vehicle: string, stops: list<string>}
 */
function skipRoute(): array
{
    $vehicle = Uuid::generate()->value;
    $s1 = Uuid::generate()->value;
    $s2 = Uuid::generate()->value;
    $s3 = Uuid::generate()->value;

    app(CommandBus::class)->dispatch(new AssembleDailyRoute(
        vehicleId: $vehicle,
        routeDate: SKIP_DATE,
        stops: [
            new RouteStopInput(shipmentId: $s1, sequence: 1),
            new RouteStopInput(shipmentId: $s2, sequence: 2),
            new RouteStopInput(shipmentId: $s3, sequence: 3),
        ],
    ));

    return ['vehicle' => $vehicle, 'stops' => [$s1, $s2, $s3]];
}

it('salta una parada y la marca como SKIPPED', function (): void {
    $r = skipRoute();
    $bus = app(CommandBus::class);

    $bus->dispatch(new SkipRouteStop(
        shipmentId: $r['stops'][0],
        occurredAt: SKIP_AT,
        reason: 'cerrado temporalmente',
    ));

    /** @var DriverRouteView|null $route */
    $route = app(QueryBus::class)->ask(new GetDriverRoute(vehicleId: $r['vehicle']));
    $stop = collect($route->stops)->first(fn (RouteStopView $s) => $s->shipmentId === $r['stops'][0]);

    expect($stop)->not->toBeNull()
        ->and($stop->status)->toBe('SKIPPED');
});

it('retoma una parada saltada y la devuelve a PENDING', function (): void {
    $r = skipRoute();
    $bus = app(CommandBus::class);

    $bus->dispatch(new SkipRouteStop(shipmentId: $r['stops'][0], occurredAt: SKIP_AT));
    $bus->dispatch(new UnskipRouteStop(shipmentId: $r['stops'][0], occurredAt: SKIP_AT));

    /** @var DriverRouteView|null $route */
    $route = app(QueryBus::class)->ask(new GetDriverRoute(vehicleId: $r['vehicle']));
    $stop = collect($route->stops)->first(fn (RouteStopView $s) => $s->shipmentId === $r['stops'][0]);

    expect($stop)->not->toBeNull()
        ->and($stop->status)->toBe('PENDING');
});

it('reordena las paradas pendientes/saltadas', function (): void {
    $r = skipRoute();
    $bus = app(CommandBus::class);

    $bus->dispatch(new ReorderRouteStops(
        vehicleId: $r['vehicle'],
        shipmentIdsInOrder: [$r['stops'][2], $r['stops'][1], $r['stops'][0]],
        occurredAt: SKIP_AT,
    ));

    /** @var DriverRouteView|null $route */
    $route = app(QueryBus::class)->ask(new GetDriverRoute(vehicleId: $r['vehicle']));
    $sequences = collect($route->stops)->map(fn (RouteStopView $s) => $s->shipmentId)->values()->all();

    expect($sequences)->toBe([$r['stops'][2], $r['stops'][1], $r['stops'][0]]);
});

it('skip es idempotente: re-skip no duplica evento', function (): void {
    $r = skipRoute();
    $bus = app(CommandBus::class);

    $bus->dispatch(new SkipRouteStop(shipmentId: $r['stops'][0], occurredAt: SKIP_AT));
    $bus->dispatch(new SkipRouteStop(shipmentId: $r['stops'][0], occurredAt: SKIP_AT));

    /** @var DriverRouteView|null $route */
    $route = app(QueryBus::class)->ask(new GetDriverRoute(vehicleId: $r['vehicle']));
    $stop = collect($route->stops)->first(fn (RouteStopView $s) => $s->shipmentId === $r['stops'][0]);

    expect($stop)->not->toBeNull()
        ->and($stop->status)->toBe('SKIPPED');
});

it('rechaza reorden con cantidad incorrecta de paradas', function (): void {
    $r = skipRoute();
    $bus = app(CommandBus::class);

    expect(fn () => $bus->dispatch(new ReorderRouteStops(
        vehicleId: $r['vehicle'],
        shipmentIdsInOrder: [$r['stops'][0], $r['stops'][1]],
        occurredAt: SKIP_AT,
    )))->toThrow(ExecutionException::class);
});

it('los endpoints HTTP skip/unskip responden con la parada actualizada', function (): void {
    $r = skipRoute();

    $this->postJson("/api/v1/app/deliveries/{$r['stops'][1]}/skip", [
        'occurred_at' => SKIP_AT,
        'reason' => 'acceso difícil',
    ])->assertOk()
        ->assertJsonPath('data.status', 'SKIPPED');

    $this->postJson("/api/v1/app/deliveries/{$r['stops'][1]}/unskip", [
        'occurred_at' => SKIP_AT,
    ])->assertOk()
        ->assertJsonPath('data.status', 'PENDING');
});

it('el endpoint HTTP reorder responde con la ruta actualizada', function (): void {
    $r = skipRoute();

    $this->postJson("/api/v1/app/vehicles/{$r['vehicle']}/route/reorder", [
        'shipment_ids' => [$r['stops'][2], $r['stops'][0], $r['stops'][1]],
        'occurred_at' => SKIP_AT,
    ])->assertOk()
        ->assertJsonPath('data.stops.0.shipment_id', $r['stops'][2]);
});
