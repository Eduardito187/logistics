<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Logistics\Network\Domain\ValueObject\Department;
use Logistics\Network\Infrastructure\Persistence\Eloquent\NodeRecord;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLocationRecord;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseProductBarcodeRecord;
use Logistics\Warehouse\Presentation\Filament\Resources\ProductBarcodeResource\Pages\CreateProductBarcode;
use Logistics\Warehouse\Presentation\Filament\Resources\WarehouseLocationResource\Pages\CreateWarehouseLocation;
use Logistics\Warehouse\Presentation\Filament\Support\WarehouseNodeNames;

/**
 * Cobertura del ALTA (handleRecordCreation) de las Resources del WMS: a diferencia del render, estas páginas no
 * persisten con Eloquent sino que despachan el comando CQRS (CreateLocation / RegisterProductBarcode) y después
 * recuperan el record por su clave natural para la redirección. Enviar el formulario ejecuta ese camino de punta
 * a punta. Corre contra logistics_test; skip sin PostgreSQL.
 */
beforeEach(function (): void {
    if (env('DB_CONNECTION') !== 'pgsql') {
        return;
    }
    Filament::setCurrentPanel('admin');
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    $this->actingAs($admin);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('crea una ubicación despachando el comando CQRS y la recupera por su clave natural', function (): void {
    $node = NodeRecord::factory()->inDepartment(Department::LaPaz)->create();
    // El mapa de opciones del select se cachea con TTL corto: lo invalidamos para que incluya el nodo recién
    // creado (nombre → id legible; nunca UUID a la vista) y la validación del Select acepte el valor.
    Cache::forget('admin:node-names:warehouse');
    $nodeId = (string) $node->getKey();
    expect(WarehouseNodeNames::map())->toHaveKey($nodeId);

    Livewire::test(CreateWarehouseLocation::class)
        ->fillForm([
            'node_id' => $nodeId,
            'code' => 'A-07-02-C',
            'zone' => 'A',
            'aisle' => '07',
            'rack' => '02',
            'bin' => 'C',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $record = WarehouseLocationRecord::query()
        ->where('node_id', $nodeId)
        ->where('code', 'A-07-02-C')
        ->first();

    expect($record)->not->toBeNull()
        ->and($record?->active)->toBeTrue();
});

it('registra un mapeo código de barras → SKU despachando el comando CQRS', function (): void {
    Livewire::test(CreateProductBarcode::class)
        ->fillForm([
            'barcode' => '7509999999999',
            'sku' => 'SKU-CREATE-1',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $record = WarehouseProductBarcodeRecord::query()
        ->where('sku', 'SKU-CREATE-1')
        ->first();

    expect($record)->not->toBeNull();
});
