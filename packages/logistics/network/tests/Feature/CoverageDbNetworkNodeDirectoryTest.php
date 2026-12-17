<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Logistics\Network\Application\Contract\NetworkNodeDirectory;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Cobertura del directorio de nodos sobre `network_nodes` (Patrón 4 del brief): lecturas puntuales por el
 * query builder (departmentOf/typeOf/hubOfDepartment/carrierHub). Se insertan filas con DB::table usando
 * UUID válidos para las columnas uuid. Corre contra logistics_test; skip sin PostgreSQL.
 */
beforeEach(function (): void {})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/**
 * Inserta un nodo directamente en `network_nodes` y devuelve su UUID.
 */
function coverageInsertNode(string $type, string $status, ?string $department): string
{
    $id = Uuid::generate()->value;
    DB::table('network_nodes')->insert([
        'id' => $id,
        'code' => 'DIR-'.random_int(100000, 999999),
        'name' => 'Nodo directorio',
        'type' => $type,
        'lat' => -16.5,
        'lng' => -68.15,
        'status' => $status,
        'department' => $department,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $id;
}

it('resuelve el departamento y el tipo canónico de un nodo', function (): void {
    $id = coverageInsertNode('distribution_center', 'active', 'la_paz');

    /** @var NetworkNodeDirectory $directory */
    $directory = app(NetworkNodeDirectory::class);

    expect($directory->departmentOf($id))->toBe('la_paz')
        ->and($directory->typeOf($id))->toBe('distribution_center');
});

it('devuelve null cuando el nodo no existe o no tiene departamento', function (): void {
    $id = coverageInsertNode('store', 'active', null);

    /** @var NetworkNodeDirectory $directory */
    $directory = app(NetworkNodeDirectory::class);

    expect($directory->departmentOf($id))->toBeNull()
        ->and($directory->departmentOf(Uuid::generate()->value))->toBeNull()
        ->and($directory->typeOf(Uuid::generate()->value))->toBeNull();
});

it('encuentra el hub de un departamento entre los nodos activos de distribución', function (): void {
    $department = 'santa_cruz';
    $hub = coverageInsertNode('central_warehouse', 'active', $department);

    /** @var NetworkNodeDirectory $directory */
    $directory = app(NetworkNodeDirectory::class);

    // El hub es un nodo de distribución ACTIVO del departamento; un departamento desconocido da null.
    expect($directory->hubOfDepartment($department))->toBe($hub)
        ->and($directory->hubOfDepartment('departamento-inexistente'))->toBeNull();
});

it('devuelve un punto de handoff como carrier hub', function (): void {
    coverageInsertNode('carrier_hub', 'active', 'la_paz');

    /** @var NetworkNodeDirectory $directory */
    $directory = app(NetworkNodeDirectory::class);

    expect($directory->carrierHub(null))->not->toBeNull()
        ->and($directory->carrierHub(Uuid::generate()->value))->not->toBeNull();
});
