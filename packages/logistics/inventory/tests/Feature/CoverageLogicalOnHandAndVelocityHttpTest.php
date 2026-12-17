<?php

declare(strict_types=1);

use Logistics\Inventory\Application\Command\ReceiveStock\ReceiveStock;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Cobertura de los controllers HTTP de inventario que la ola anterior dejó fuera: on-hand LÓGICO por
 * almacén (GetLogicalOnHandController) y velocidad de salida por SKU (GetSkuVelocityController). Patrón F
 * del brief: se omite el middleware de puerta para ejercitar el contrato del controller (envelope `data`,
 * validación de parámetros) y la cadena CQRS detrás. Se siembra por el CommandBus real. Corre contra
 * logistics_test; skip sin PostgreSQL.
 */
beforeEach(function (): void {
    if (env('DB_CONNECTION') !== 'pgsql') {
        return;
    }
    $this->withoutMiddleware();
    $this->commands = app(CommandBus::class);
    $this->warehouse = Uuid::generate()->value;
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/**
 * Siembra un lote por el bus de comandos (owned si $seller es null, FBD en consignación si no).
 */
function coverageInventoryReceive(CommandBus $bus, string $warehouse, string $sku, int $qty, ?string $seller = null): void
{
    $bus->dispatch(new ReceiveStock(
        warehouseId: $warehouse,
        sku: $sku,
        quantity: $qty,
        fulfillmentMode: $seller !== null ? 'fbd' : 'owned',
        ownerPartyId: $seller,
        unitCostCents: 180000,
    ));
}

it('devuelve el on-hand lógico por almacén sumando los dueños', function (): void {
    $seller = Uuid::generate()->value;
    coverageInventoryReceive($this->commands, $this->warehouse, 'LOG-1', 40);
    coverageInventoryReceive($this->commands, $this->warehouse, 'LOG-1', 25, $seller);

    $response = $this->getJson('/api/v1/integrations/inventory/logical-on-hand?'.http_build_query([
        'warehouse_id' => $this->warehouse,
    ]))->assertOk()->assertJsonStructure(['data']);

    $rows = collect($response->json('data'))->firstWhere('sku', 'LOG-1');
    expect($rows)->not->toBeNull()
        ->and((int) $rows['on_hand'])->toBe(65);
});

it('rechaza el on-hand lógico sin warehouse_id', function (): void {
    $this->getJson('/api/v1/integrations/inventory/logical-on-hand')
        ->assertStatus(422);
});

it('devuelve la velocidad de salida por SKU como lista', function (): void {
    coverageInventoryReceive($this->commands, $this->warehouse, 'VEL-1', 30);

    $this->getJson('/api/v1/integrations/inventory/velocity?'.http_build_query([
        'warehouse_id' => $this->warehouse,
    ]))->assertOk()
        ->assertJsonStructure(['data']);
});

it('devuelve la velocidad de salida sin parámetros opcionales', function (): void {
    $this->getJson('/api/v1/integrations/inventory/velocity')
        ->assertOk()
        ->assertJsonStructure(['data']);
});
