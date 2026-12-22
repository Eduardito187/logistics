<?php

declare(strict_types=1);

use App\Support\Cockpit\GlobalSearch;
use Commerce\Orders\Infrastructure\Persistence\Eloquent\Model\OrderRecord;
use Logistics\Carriers\Infrastructure\Persistence\Eloquent\Model\CarrierRecord;
use Logistics\Fleet\Database\Factories\DriverFactory;
use Logistics\Fleet\Database\Factories\VehicleFactory;
use Logistics\Network\Infrastructure\Persistence\Eloquent\NodeRecord;
use Logistics\Shipments\Infrastructure\Persistence\Eloquent\ShipmentRecord;

/**
 * Búsqueda transversal del ⌘K: resuelve texto libre contra 7 ejes (vehículo, chofer, envío, nodo,
 * transportista, cliente, pedido OMS) devolviendo referencias legibles, nunca UUIDs. Contra logistics_test.
 */
const GS_TOKEN = 'ZZQXTEST';

/** @return list<string> tipos devueltos por la búsqueda */
function gsTypes(array $results): array
{
    return array_values(array_map(static fn (array $r): string => $r['type'], $results));
}

it('devuelve vacío (sin tocar la BD) para una consulta de menos de 3 caracteres', function (): void {
    // Umbral de 3 caracteres: evita el seq scan por tecla del `ilike '%x%'` sobre ~9 tablas.
    expect((new GlobalSearch)->search('a'))->toBe([])
        ->and((new GlobalSearch)->search('ab'))->toBe([])
        ->and((new GlobalSearch)->search('  b '))->toBe([])
        ->and((new GlobalSearch)->search(' '))->toBe([]);
});

it('resuelve las 7 fuentes con una referencia legible (sin UUID en el título)', function (): void {
    VehicleFactory::new()->create(['plate' => GS_TOKEN.'-123', 'make' => 'Volvo', 'model' => 'FH', 'status' => 'maintenance']);
    DriverFactory::new()->create(['name' => GS_TOKEN.' Chofer', 'active' => false]);
    ShipmentRecord::factory()->create([
        'external_id' => GS_TOKEN.'-ORD-1',
        'customer_name' => GS_TOKEN.' Cliente',
        'status' => 'DELIVERED',
    ]);
    NodeRecord::factory()->create(['code' => GS_TOKEN.'-CD', 'name' => GS_TOKEN.' Nodo']);
    CarrierRecord::factory()->create(['name' => GS_TOKEN.' Transporte', 'status' => 'suspended']);
    OrderRecord::factory()->create(['ship_to' => ['customer_name' => GS_TOKEN.' Cliente', 'address' => 'x']]);

    $results = (new GlobalSearch)->search(GS_TOKEN);
    $types = gsTypes($results);

    expect($types)->toContain('vehicle')
        ->and($types)->toContain('driver')
        ->and($types)->toContain('shipment')
        ->and($types)->toContain('node')
        ->and($types)->toContain('carrier')
        ->and($types)->toContain('customer')
        ->and($types)->toContain('order');

    // Ningún título es un UUID (regla dura del cockpit): el id viaja aparte.
    foreach ($results as $r) {
        expect($r['title'])->not->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-/i');
        expect($r['id'])->toBeString();
    }
});

it('no devuelve nada cuando ninguna entidad matchea', function (): void {
    VehicleFactory::new()->create(['plate' => 'OTRA-999']);

    expect((new GlobalSearch)->search('NADAQUEVER'))->toBe([]);
});
