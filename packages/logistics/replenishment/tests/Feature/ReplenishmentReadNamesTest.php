<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Logistics\Fleet\Infrastructure\Persistence\Eloquent\Model\VehicleModel;
use Logistics\Replenishment\Presentation\Filament\Support\ReplenishmentReadNames;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Cobertura del resolutor de nombres legibles de la capa Filament de reabastecimiento
 * ({@see ReplenishmentReadNames}): mapas cacheados id→etiqueta de nodos y vehículos (sin query por fila,
 * P0-2) y la etiqueta de producto cacheada por SKU (P1-12). Ejercita el camino con datos reales y la
 * degradación a id/etiqueta neutra. Requiere PostgreSQL.
 */
beforeEach(function (): void {
    if (config('database.default') !== 'pgsql') {
        $this->markTestSkipped('requiere pgsql');
    }

    // Los mapas se cachean con TTL corto; se limpia para que cada aserción lea el estado recién sembrado.
    Cache::flush();
});

it('resuelve el nombre legible de un nodo desde el mapa cacheado', function (): void {
    $nodeId = Uuid::generate()->value;
    DB::table('network_nodes')->insert([
        'id' => $nodeId,
        'code' => 'REP-HUB',
        'name' => 'Replenishment Hub',
        'type' => 'warehouse',
        'lat' => -17.78,
        'lng' => -63.18,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(ReplenishmentReadNames::nodeLabel($nodeId))->toBe('Replenishment Hub (REP-HUB)')
        ->and(ReplenishmentReadNames::nodeMap())->toHaveKey($nodeId);
});

it('devuelve el id o etiqueta neutra cuando el nodo no resuelve', function (): void {
    expect(ReplenishmentReadNames::nodeLabel(''))->toBe('')
        ->and(ReplenishmentReadNames::nodeLabel('no-existe'))->toBe('no-existe')
        ->and(ReplenishmentReadNames::nodeMap())->toBeArray();
});

it('resuelve la placa de un vehículo desde el mapa cacheado', function (): void {
    $vehicle = VehicleModel::factory()->create(['plate' => 'REP1234']);

    expect(ReplenishmentReadNames::vehicleLabel((string) $vehicle->getKey()))->toBe('REP1234')
        ->and(ReplenishmentReadNames::vehicleMap())->toHaveKey((string) $vehicle->getKey());
});

it('degrada la etiqueta de vehículo: guion si es nulo/vacío, el id si no resuelve', function (): void {
    expect(ReplenishmentReadNames::vehicleLabel(null))->toBe('—')
        ->and(ReplenishmentReadNames::vehicleLabel(''))->toBe('—')
        ->and(ReplenishmentReadNames::vehicleLabel('no-existe'))->toBe('no-existe');
});

it('cae al SKU cuando el catálogo no tiene el producto (nunca "bulto" ni vacío)', function (): void {
    expect(ReplenishmentReadNames::productLabel('DIS-INEXISTENTE-REP'))->toContain('DIS-INEXISTENTE-REP')
        ->and(ReplenishmentReadNames::productLabel(''))->toBeString()->not->toBe('');
});
