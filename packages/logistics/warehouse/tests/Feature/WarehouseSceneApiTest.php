<?php

declare(strict_types=1);

use Logistics\Network\Domain\ValueObject\Department;
use Logistics\Network\Infrastructure\Persistence\Eloquent\NodeRecord;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLocationRecord;

/**
 * API de la escena del gemelo 3D del WMS (RT-002 / DX-002): GET scene (JSON mínimo por bin, teselado) y
 * GET scene.gltf (export glTF 2.0 con stats en cabeceras). Se prueban el camino feliz (200), la validación
 * (422) y el alcance por ciudad/nodo (403). warehouseAppBearer() vive en WarehouseFieldApiTest (mismo
 * proceso Pest). Corre contra logistics_test; skip sin PostgreSQL (la escena agrega en SQL).
 */
beforeEach(function (): void {
    if (env('DB_CONNECTION') !== 'pgsql') {
        return;
    }
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). La escena agrega en SQL.',
);

it('devuelve la escena de un nodo en formato rich', function (): void {
    [$token] = warehouseAppBearer();
    $node = NodeRecord::factory()->inDepartment(Department::LaPaz)->create();
    WarehouseLocationRecord::factory()->forNode($node->getKey())->create([
        'pos_x' => 1.0, 'pos_y' => 2.0, 'pos_z' => 0.0,
    ]);

    $this->withToken($token)
        ->getJson('/api/v1/app/warehouse/scene?node_id='.$node->getKey())
        ->assertOk()
        ->assertJsonPath('data.node_id', $node->getKey())
        ->assertJsonStructure(['data' => ['node_id', 'bins', 'tiling']]);
});

it('devuelve la escena en formato packed (columnar)', function (): void {
    [$token] = warehouseAppBearer();
    $node = NodeRecord::factory()->inDepartment(Department::LaPaz)->create();
    WarehouseLocationRecord::factory()->forNode($node->getKey())->create([
        'pos_x' => 1.0, 'pos_y' => 2.0, 'pos_z' => 0.0,
    ]);

    $this->withToken($token)
        ->getJson('/api/v1/app/warehouse/scene?node_id='.$node->getKey().'&format=packed&mode=rotation&cell=10')
        ->assertOk()
        ->assertJsonPath('data.format', 'packed');
});

it('exige el node_id de la escena (422)', function (): void {
    [$token] = warehouseAppBearer();

    $this->withToken($token)
        ->getJson('/api/v1/app/warehouse/scene')
        ->assertStatus(422)
        ->assertJsonPath('code', 'validation_failed');
});

it('exporta la escena de un nodo a glTF con stats en cabeceras', function (): void {
    [$token] = warehouseAppBearer();
    $node = NodeRecord::factory()->inDepartment(Department::LaPaz)->create();
    WarehouseLocationRecord::factory()->forNode($node->getKey())->create([
        'pos_x' => 1.0, 'pos_y' => 2.0, 'pos_z' => 0.0,
    ]);

    $response = $this->withToken($token)
        ->getJson('/api/v1/app/warehouse/scene.gltf?node_id='.$node->getKey())
        ->assertOk();

    $response->assertHeader('X-Scene-Nodes')
        ->assertHeader('X-Scene-Materials');
});

it('exige el node_id del export glTF (422)', function (): void {
    [$token] = warehouseAppBearer();

    $this->withToken($token)
        ->getJson('/api/v1/app/warehouse/scene.gltf')
        ->assertStatus(422)
        ->assertJsonPath('code', 'validation_failed');
});

it('niega la escena de un nodo fuera del alcance del usuario (403)', function (): void {
    [$token] = warehouseAppBearer(Department::LaPaz->value);
    $node = NodeRecord::factory()->inDepartment(Department::SantaCruz)->create();

    $this->withToken($token)
        ->getJson('/api/v1/app/warehouse/scene?node_id='.$node->getKey())
        ->assertStatus(403)
        ->assertJsonPath('code', 'out_of_scope_city');
});
