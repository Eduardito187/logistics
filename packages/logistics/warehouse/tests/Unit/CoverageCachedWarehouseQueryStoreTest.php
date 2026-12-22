<?php

declare(strict_types=1);

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\ReadStore\CachedWarehouseQueryStore;
use Logistics\Warehouse\Infrastructure\ReadModel\WarehouseLayoutCache;
use Tests\TestCase;

/**
 * Cobertura del decorador cacheado del lado de lectura del WMS (W-068). Usa un store interno de prueba que
 * cuenta cuántas veces se consulta en vivo y una caché real sobre el driver `array`, para comprobar:
 *   - MISS: la primera lectura del layout baja al store interno;
 *   - HIT: la segunda lectura del mismo nodo se sirve de caché (no vuelve a bajar);
 *   - caché deshabilitada: siempre lee en vivo;
 *   - el resto de las lecturas pasan directo al store interno (no se cachean).
 * Necesita el contenedor (caché/config), por eso el TestCase completo.
 */
uses(TestCase::class);

/**
 * Store interno de prueba: cuenta las llamadas a los métodos ejercitados y devuelve formas primitivas
 * mínimas pero válidas según el contrato de lectura del WMS.
 */
final class CoverageFakeWarehouseQueryStore implements WarehouseQueryStore
{
    public int $layoutCalls = 0;

    public int $locationsCalls = 0;

    public function locationsByNode(string $nodeId, ?bool $activeOnly = null, int $limit = 100, int $offset = 0): array
    {
        $this->locationsCalls++;

        return [];
    }

    public function locationsForSku(string $sku, ?string $nodeId = null, bool $withStockOnly = true, int $limit = 100, int $offset = 0): array
    {
        return [];
    }

    public function countLocationsForSku(string $sku, ?string $nodeId = null, bool $withStockOnly = true): int
    {
        return 0;
    }

    public function warehouseLayout(string $nodeId): array
    {
        $this->layoutCalls++;

        return ['layout' => null, 'bins' => []];
    }

    public function warehouseLayoutAt(string $nodeId, string $at): array
    {
        return ['layout' => null, 'bins' => []];
    }

    public function inventoryByLocation(string $locationId): array
    {
        return [];
    }

    public function pickPlanForSku(string $sku, ?string $nodeId = null, int $limit = 100, int $offset = 0): array
    {
        return [];
    }

    public function resolveBarcode(string $barcode): ?string
    {
        return null;
    }

    public function cycleCounts(?string $nodeId = null, ?string $sku = null, int $limit = 100, int $offset = 0): array
    {
        return [];
    }

    public function physicalOnHandByNode(string $nodeId, int $limit = 1000, ?string $afterSku = null): array
    {
        return [];
    }
}

it('cachea el layout: MISS baja al store y HIT lo sirve de caché', function (): void {
    $inner = new CoverageFakeWarehouseQueryStore;
    $cache = new WarehouseLayoutCache(new Repository(new ArrayStore), true, 30, 60);
    $store = new CachedWarehouseQueryStore($inner, $cache);
    $nodeId = '0190a0b0-0000-7000-8000-00000000c0a1';

    expect($store->warehouseLayout($nodeId))->toBe(['layout' => null, 'bins' => []]);
    expect($inner->layoutCalls)->toBe(1);

    // Segunda lectura del mismo nodo: HIT, no vuelve a bajar al store.
    $store->warehouseLayout($nodeId);
    expect($inner->layoutCalls)->toBe(1);
});

it('con la caché deshabilitada siempre lee en vivo', function (): void {
    $inner = new CoverageFakeWarehouseQueryStore;
    $cache = new WarehouseLayoutCache(new Repository(new ArrayStore), false, 30, 60);
    $store = new CachedWarehouseQueryStore($inner, $cache);
    $nodeId = '0190a0b0-0000-7000-8000-00000000c0b2';

    $store->warehouseLayout($nodeId);
    $store->warehouseLayout($nodeId);

    expect($inner->layoutCalls)->toBe(2);
});

it('las lecturas no cacheadas pasan directo al store interno', function (): void {
    $inner = new CoverageFakeWarehouseQueryStore;
    $cache = new WarehouseLayoutCache(new Repository(new ArrayStore), true, 30, 60);
    $store = new CachedWarehouseQueryStore($inner, $cache);

    $store->locationsByNode('0190a0b0-0000-7000-8000-00000000c0c3');

    expect($inner->locationsCalls)->toBe(1);
});
