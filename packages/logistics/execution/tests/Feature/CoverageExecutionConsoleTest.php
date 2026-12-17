<?php

declare(strict_types=1);

use Logistics\Execution\Application\Command\AssembleDailyRoute\AssembleDailyRoute;
use Logistics\Execution\Application\Command\AssembleDailyRoute\RouteStopInput;
use Logistics\Execution\Infrastructure\Persistence\Eloquent\DeliveryRecord;
use Logistics\Execution\Infrastructure\Persistence\Eloquent\FailureReasonRecord;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Cobertura de los comandos de consola de Ejecución (backfills de consistencia y seeder de catálogo).
 * Verifica el código de salida y el efecto en la base. No caza bugs: ejercita las firmas reales.
 */
beforeEach(function (): void {
    // nada
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('avanza a LOADED las entregas atascadas en PENDING', function (): void {
    $pending = DeliveryRecord::factory()->create(['status' => 'PENDING']);

    $exit = $this->artisan('logistics:execution:advance-stuck-deliveries')->run();

    expect($exit)->toBeInt()->toBe(0)
        ->and(DeliveryRecord::query()->whereKey($pending->id)->value('status'))->toBe('LOADED');
});

it('informa en dry-run cuantas entregas avanzaria sin escribir', function (): void {
    $pending = DeliveryRecord::factory()->create(['status' => 'PENDING']);

    $exit = $this->artisan('logistics:execution:advance-stuck-deliveries', ['--dry-run' => true])->run();

    expect($exit)->toBeInt()->toBe(0)
        ->and(DeliveryRecord::query()->whereKey($pending->id)->value('status'))->toBe('PENDING');
});

it('no hace nada cuando no hay entregas en PENDING', function (): void {
    $exit = $this->artisan('logistics:execution:advance-stuck-deliveries')->run();

    expect($exit)->toBeInt()->toBe(0);
});

it('no abre nada cuando no hay envios en ruta sin entrega', function (): void {
    $exit = $this->artisan('logistics:execution:open-missing-deliveries')->run();

    expect($exit)->toBeInt()->toBe(0);
});

it('abre en dry-run las entregas faltantes de los envios en ruta', function (): void {
    coverageConsoleAssembleRoute();

    // Sin --force: dry-run, informa pero no abre entregas.
    $exit = $this->artisan('logistics:execution:open-missing-deliveries')->run();

    expect($exit)->toBeInt()->toBe(0)
        ->and(DeliveryRecord::query()->count())->toBe(0);
});

it('abre con --force las entregas faltantes de los envios en ruta', function (): void {
    coverageConsoleAssembleRoute();

    $exit = $this->artisan('logistics:execution:open-missing-deliveries', ['--force' => true])->run();

    expect($exit)->toBeInt()->toBe(0)
        ->and(DeliveryRecord::query()->count())->toBeGreaterThan(0);
});

it('siembra los motivos de entrega fallida de fabrica de forma idempotente', function (): void {
    $first = $this->artisan('logistics:execution:seed-failure-reasons')->run();
    $afterFirst = FailureReasonRecord::query()->count();

    $second = $this->artisan('logistics:execution:seed-failure-reasons')->run();

    expect($first)->toBeInt()->toBe(0)
        ->and($second)->toBeInt()->toBe(0)
        ->and($afterFirst)->toBe(5)
        ->and(FailureReasonRecord::query()->count())->toBe(5);
});

/**
 * Arma una ruta del día con una parada (envío sin entrega abierta) por el CommandBus, para que los backfills
 * de open-missing encuentren un envío en ruta sin entrega en execution.
 */
function coverageConsoleAssembleRoute(): void
{
    app(CommandBus::class)->dispatch(new AssembleDailyRoute(
        vehicleId: Uuid::generate()->value,
        routeDate: '2026-10-13',
        stops: [
            new RouteStopInput(
                shipmentId: Uuid::generate()->value,
                sequence: 1,
                orderReference: 'ORD-1',
                customerName: 'Cliente Uno',
                address: 'Av. Siempre Viva 1',
                etaAt: '2026-10-13T09:00:00+00:00',
                lat: -16.5,
                lng: -68.15,
            ),
        ],
    ));
}
