<?php

declare(strict_types=1);

use App\Enums\Role;
use App\Http\Middleware\EnsureDeviceToken;
use App\Http\Middleware\IdempotentRequests;
use App\Models\User;
use Logistics\Execution\Application\Contract\LocationInventoryWriter;
use Logistics\Execution\Application\Contract\ProductBarcodeResolver;
use Logistics\Execution\Application\Contract\WarehouseLocationReader;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\PhysicalUnitRecord;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\ShipmentLineRecord;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\ShipmentRecord;

/**
 * OLA 3.2/4.3/4.4 — Picking worklist: el preparador arma la lista de recojo de un envío (qué bultos, de qué
 * ubicación del WMS), confirma por escaneo (etiqueta de bulto o código de barras de producto), se descuenta
 * inventario de la ubicación y la lista se cierra al completar; lo no recogido queda como saldo.
 */
beforeEach(function (): void {
    $this->withoutMiddleware([EnsureDeviceToken::class, IdempotentRequests::class]);

    // Spy del escritor de inventario del WMS: captura cada descuento (ubicación, SKU, delta, motivo).
    $this->inventorySpy = new class implements LocationInventoryWriter
    {
        /** @var list<array{location_id: string, sku: string, delta: int, reason: string}> */
        public array $calls = [];

        public function adjust(string $locationId, string $sku, int $delta, string $reason): void
        {
            $this->calls[] = ['location_id' => $locationId, 'sku' => $sku, 'delta' => $delta, 'reason' => $reason];
        }
    };
    $this->app->instance(LocationInventoryWriter::class, $this->inventorySpy);

    // Stub del WMS: SKU-A vive en la ubicación LOC-A (A-01); SKU-B no está ubicado (sin descuento).
    $this->app->instance(WarehouseLocationReader::class, new class implements WarehouseLocationReader
    {
        public function locationsForSku(string $sku, ?string $nodeId = null): array
        {
            if ($sku === 'SKU-A') {
                return [[
                    'location_id' => 'LOC-A',
                    'node_id' => 'NODE-CD',
                    'code' => 'A-01',
                    'sku' => 'SKU-A',
                    'quantity' => 50,
                ]];
            }

            return [];
        }
    });

    // Stub del resolutor de código de barras: EAN-A → SKU-A.
    $this->app->instance(ProductBarcodeResolver::class, new class implements ProductBarcodeResolver
    {
        public function resolve(string $barcode): ?string
        {
            return $barcode === 'EAN-A' ? 'SKU-A' : null;
        }
    });
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/**
 * Crea un envío con dos líneas (SKU-A ×2 bultos, SKU-B ×1 bulto) y devuelve [shipmentId, unitIdsSkuA].
 *
 * @return array{0: string, 1: list<string>, 2: string}
 */
function seedPickShipment(): array
{
    $shipment = ShipmentRecord::factory()->create();

    $lineA = ShipmentLineRecord::factory()->create([
        'shipment_id' => $shipment->id,
        'sku' => 'SKU-A',
        'product_name' => 'Taladro',
        'quantity' => 2,
    ]);
    $lineB = ShipmentLineRecord::factory()->create([
        'shipment_id' => $shipment->id,
        'sku' => 'SKU-B',
        'product_name' => 'Martillo',
        'quantity' => 1,
    ]);

    $skuAUnits = [];
    foreach ([$lineA->id, $lineA->id, $lineB->id] as $index => $lineId) {
        $unit = PhysicalUnitRecord::factory()->create([
            'id' => Uuid::generate()->value,
            'shipment_id' => $shipment->id,
            'line_id' => $lineId,
            'unit_index' => $index + 1,
        ]);
        if ($lineId === $lineA->id) {
            $skuAUnits[] = (string) $unit->id;
        }
    }

    return [(string) $shipment->id, $skuAUnits, (string) $lineB->id];
}

function actingAsPicker(): void
{
    $user = User::factory()->create();
    $user->assignRole(Role::Preparador);
    test()->actingAs($user, 'sanctum');
}

it('assembles the worklist with locations and product label (name + SKU)', function (): void {
    [$shipment] = seedPickShipment();
    actingAsPicker();

    $response = $this->postJson("/api/v1/app/picking/{$shipment}")
        ->assertStatus(201)
        ->assertJsonPath('data.status', 'OPEN')
        ->assertJsonPath('data.summary.total', 3)
        ->assertJsonPath('data.summary.pending_pick', 3)
        ->assertJsonPath('data.summary.picked', 0);

    $lines = $response->json('data.lines');
    expect($lines)->toHaveCount(3);

    $skuA = collect($lines)->firstWhere('sku', 'SKU-A');
    expect($skuA['location_code'])->toBe('A-01')
        ->and($skuA['location_id'])->toBe('LOC-A')
        ->and($skuA['product_label'])->toBe('Taladro (SKU-A)')
        ->and($skuA['picked'])->toBeFalse();

    // SKU-B no tiene ubicación en el WMS: el renglón existe igual, sin ubicación.
    $skuB = collect($lines)->firstWhere('sku', 'SKU-B');
    expect($skuB['location_id'])->toBeNull();
});

it('confirms a pick by bulto label, decrements inventory and grows the balance', function (): void {
    [$shipment, $skuAUnits] = seedPickShipment();
    actingAsPicker();
    $this->postJson("/api/v1/app/picking/{$shipment}")->assertStatus(201);

    $this->postJson("/api/v1/app/picking/{$shipment}/confirm", ['unit_id' => $skuAUnits[0]])
        ->assertOk()
        ->assertJsonPath('data.status', 'PICKING')
        ->assertJsonPath('data.summary.picked', 1)
        ->assertJsonPath('data.summary.pending_pick', 2);

    expect($this->inventorySpy->calls)->toHaveCount(1)
        ->and($this->inventorySpy->calls[0])->toMatchArray([
            'location_id' => 'LOC-A',
            'sku' => 'SKU-A',
            'delta' => -1,
            'reason' => 'pick',
        ]);
});

it('confirms a pick by product barcode (first pending unit of that SKU)', function (): void {
    [$shipment] = seedPickShipment();
    actingAsPicker();
    $this->postJson("/api/v1/app/picking/{$shipment}")->assertStatus(201);

    $this->postJson("/api/v1/app/picking/{$shipment}/confirm", ['barcode' => 'EAN-A'])
        ->assertOk()
        ->assertJsonPath('data.summary.picked', 1)
        ->assertJsonPath('data.summary.pending_pick', 2);
});

it('rejects an unknown product barcode with 422', function (): void {
    [$shipment] = seedPickShipment();
    actingAsPicker();
    $this->postJson("/api/v1/app/picking/{$shipment}")->assertStatus(201);

    $this->postJson("/api/v1/app/picking/{$shipment}/confirm", ['barcode' => 'EAN-UNKNOWN'])
        ->assertStatus(422)
        ->assertJsonPath('code', 'business_rule_violation');
});

it('closes the picking when every unit is picked, leaving no balance', function (): void {
    [$shipment, $skuAUnits] = seedPickShipment();
    actingAsPicker();
    $worklist = $this->postJson("/api/v1/app/picking/{$shipment}")->assertStatus(201)->json('data.lines');

    foreach ($worklist as $line) {
        $this->postJson("/api/v1/app/picking/{$shipment}/confirm", ['unit_id' => $line['unit_id']])->assertOk();
    }

    $this->getJson("/api/v1/app/picking/{$shipment}")
        ->assertOk()
        ->assertJsonPath('data.status', 'CLOSED')
        ->assertJsonPath('data.summary.pending_pick', 0)
        ->assertJsonPath('data.summary.picked', 3);

    // Dos descuentos: solo los dos bultos de SKU-A tenían ubicación; SKU-B no la tenía.
    expect($this->inventorySpy->calls)->toHaveCount(2);
});

it('forbids a non-picker role', function (): void {
    [$shipment] = seedPickShipment();
    $user = User::factory()->create();
    $user->assignRole(Role::Chofer);
    $this->actingAs($user, 'sanctum');

    $this->postJson("/api/v1/app/picking/{$shipment}")->assertStatus(403);
});
