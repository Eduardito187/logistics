<?php

declare(strict_types=1);

use Logistics\FleetOps\Infrastructure\Persistence\Eloquent\Model\MaintenancePlanRecord;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Paginación obligatoria del lado SQL (#20) del listado de planes de mantenimiento: con `page`/`per_page`
 * el recorte baja a LIMIT/OFFSET y `meta.total` es el COUNT(*) real, no el tamaño de página ni un conteo en
 * memoria. Skip sin PostgreSQL.
 */
beforeEach(function (): void {
    $this->withoutMiddleware();
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('pagina planes de mantenimiento en SQL: meta.total = COUNT(*) y la página la recorta LIMIT/OFFSET', function (): void {
    MaintenancePlanRecord::factory()->count(7)->create();

    $total = MaintenancePlanRecord::query()->count();
    expect($total)->toBeGreaterThanOrEqual(7);

    $page1 = $this->getJson('/api/v1/app/fleetops/maintenance/plans?page=1&per_page=5')
        ->assertOk()
        ->assertJsonPath('meta.page', 1)
        ->assertJsonPath('meta.per_page', 5)
        ->assertJsonPath('meta.total', $total)
        ->assertJsonCount(5, 'data')
        ->json('data');

    $page2Ids = collect($this->getJson('/api/v1/app/fleetops/maintenance/plans?page=2&per_page=5')
        ->assertOk()
        ->assertJsonPath('meta.total', $total)
        ->json('data'))->pluck('id');

    expect(collect($page1)->pluck('id')->intersect($page2Ids))->toBeEmpty();
});

it('sin parámetros de paginación devuelve la colección completa sin meta (contrato histórico)', function (): void {
    $vehicleId = Uuid::generate()->value;
    MaintenancePlanRecord::factory()->forVehicle($vehicleId)->create();

    $this->getJson("/api/v1/app/fleetops/maintenance/plans?vehicle_id={$vehicleId}")
        ->assertOk()
        ->assertJsonMissingPath('meta')
        ->assertJsonCount(1, 'data');
});
