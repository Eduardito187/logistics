<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Logistics\Customs\Presentation\Filament\Support\CustomsReadNames;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Cobertura del resolutor de nombres legibles de la capa Filament de Aduanas ({@see CustomsReadNames}): los
 * mapas id→"nombre (código)" de nodos (todos y de depósito transitorio), las etiquetas y búsquedas de
 * proveedores y órdenes de compra de importación, y la etiqueta de producto por SKU. Ejercita tanto el camino
 * con datos reales (cuando la tabla existe) como la degradación a vacío/etiqueta neutra. Requiere PostgreSQL.
 */
beforeEach(function (): void {
    // Los mapas se cachean con TTL corto; se limpia para que cada aserción lea el estado recién sembrado.
    Cache::flush();
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('resuelve el nombre legible de un nodo y lo incluye en los mapas de red y de depósito', function (): void {
    $nodeId = Uuid::generate()->value;
    DB::table('network_nodes')->insert([
        'id' => $nodeId,
        'code' => 'CUSCOV-BW',
        'name' => 'Customs Bonded Warehouse',
        'type' => 'bonded_warehouse',
        'lat' => -16.5,
        'lng' => -68.15,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(CustomsReadNames::nodeLabel($nodeId))->toBe('Customs Bonded Warehouse (CUSCOV-BW)')
        ->and(CustomsReadNames::nodeMap())->toHaveKey($nodeId)
        ->and(CustomsReadNames::bondedNodeMap())->toHaveKey($nodeId);
});

it('devuelve etiquetas neutras para id de nodo vacío o que ya no resuelve', function (): void {
    expect(CustomsReadNames::nodeLabel(''))->toBe(__('Unknown node'))
        ->and(CustomsReadNames::nodeLabel('no-existe'))->toBe('no-existe');
});

it('resuelve proveedores (mapa, etiqueta y búsqueda) degradando si la tabla no existe', function (): void {
    if (Schema::hasTable('procurement_suppliers')) {
        DB::table('procurement_suppliers')->insert([
            'id' => Uuid::generate()->value,
            'legal_name' => 'Proveedor Exterior SA',
            'tax_id' => '123456789',
            'country' => 'BO',
            'currency' => 'BOB',
            'default_incoterm' => 'FOB',
            'status' => 'active',
            'contact_name' => 'Contacto Exterior',
            'contact_email' => 'contacto@exterior.test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // Degrada a etiqueta neutra con id vacío; con datos presentes resuelve el mapa/búsqueda sin lanzar.
    expect(CustomsReadNames::supplierLabel(''))->toBe(__('No supplier'))
        ->and(CustomsReadNames::supplierLabel('no-existe'))->toBe('no-existe')
        ->and(CustomsReadNames::supplierMap())->toBeArray()
        ->and(CustomsReadNames::supplierSearch('Proveedor'))->toBeArray()
        // Término vacío siempre devuelve vacío (no busca).
        ->and(CustomsReadNames::supplierSearch(''))->toBe([]);
});

it('busca órdenes de compra de importación degradando si la tabla no existe', function (): void {
    expect(CustomsReadNames::importPurchaseOrderSearch('PO-'))->toBeArray()
        ->and(CustomsReadNames::importPurchaseOrderSearch(''))->toBeArray();
});

it('resuelve la etiqueta de producto cayendo al SKU cuando el catálogo no lo tiene', function (): void {
    // SKU inexistente: enriquecer por el catálogo falla/no resuelve y cae al propio SKU (nunca "bulto" ni vacío).
    expect(CustomsReadNames::productLabel('DIS-INEXISTENTE-COV'))->toContain('DIS-INEXISTENTE-COV')
        ->and(CustomsReadNames::productLabel(''))->toBeString()->not->toBe('');
});
