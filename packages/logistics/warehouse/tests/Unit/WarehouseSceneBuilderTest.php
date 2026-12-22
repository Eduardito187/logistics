<?php

declare(strict_types=1);

use Logistics\Warehouse\Application\Query\GetWarehouseScene\GetWarehouseScene;
use Logistics\Warehouse\Application\Query\GetWarehouseScene\GetWarehouseSceneHandler;
use Logistics\Warehouse\Application\Query\Scene\SceneBuilder;
use Logistics\Warehouse\Application\Query\Scene\SceneColorizer;
use Logistics\Warehouse\Application\Query\Scene\SceneTiler;
use Logistics\Warehouse\Application\Query\Scene\WarehouseSceneView;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;

/**
 * La escena (RT-002) reduce el layout cacheado a lo mínimo para pintar, teselado por regiones (DX-001). El
 * builder es PHP puro: se prueba con un layout fijo, sin base.
 */
function sceneBinRow(array $overrides): array
{
    return array_merge([
        'location_id' => 'loc', 'code' => 'A-01', 'path_label' => 'A · 01', 'zone' => 'A',
        'aisle' => '01', 'rack' => '01', 'bin' => 'A', 'kind' => 'rack',
        'pos_x' => null, 'pos_y' => null, 'pos_z' => null, 'dim_w' => null, 'dim_d' => null, 'dim_h' => null,
        'max_weight_kg' => null, 'max_volume_m3' => null, 'occupied_qty' => 0, 'distinct_skus' => 0,
        'used_volume_m3' => null, 'rotation_class' => null, 'oldest_stock_at' => null, 'contents' => [],
    ], $overrides);
}

function sceneLayout(): array
{
    return [
        'layout' => ['node_id' => 'n1', 'width' => 30.0, 'depth' => 20.0, 'height' => 5.0, 'exit_x' => 1.0, 'exit_y' => 0.0],
        'bins' => [
            sceneBinRow([
                'location_id' => 'loc-a', 'code' => 'A-01-01-A',
                'pos_x' => 1.0, 'pos_y' => 2.0, 'pos_z' => 0.0, 'dim_w' => 1.0, 'dim_d' => 1.0, 'dim_h' => 2.0,
                'max_volume_m3' => 2.0, 'used_volume_m3' => 1.0, 'occupied_qty' => 5, 'distinct_skus' => 1,
                'rotation_class' => 'A', 'oldest_stock_at' => '2026-12-01T00:00:00+00:00',
                'contents' => [['sku' => 'SKU-1', 'name' => 'Microondas', 'qty' => 5, 'l_cm' => 45.0, 'w_cm' => 35.0, 'h_cm' => 28.0]],
            ]),
            sceneBinRow([
                'location_id' => 'loc-b', 'code' => 'C-03-01-A',
                'pos_x' => 25.0, 'pos_y' => 2.0, 'pos_z' => 0.0, 'dim_w' => 1.0, 'dim_d' => 1.0, 'dim_h' => 1.0,
                'occupied_qty' => 3,
            ]),
            sceneBinRow(['location_id' => 'loc-c', 'code' => 'B-02-01-A']), // sin coordenadas: no colocado
        ],
    ];
}

function sceneBuildFixture(?array $chunk = null, string $mode = 'occupancy'): WarehouseSceneView
{
    $builder = new SceneBuilder(SceneTiler::withCellSize(10.0), new SceneColorizer($mode));

    return $builder->build('n1', sceneLayout(), new DateTimeImmutable('2026-12-11T00:00:00+00:00'), $chunk);
}

it('separa colocados de no colocados y arma el teselado', function (): void {
    $scene = sceneBuildFixture();
    $array = $scene->toArray();

    expect($array['placed'])->toBe(2)
        ->and($array['unplaced'])->toBe(1)
        ->and($array['total'])->toBe(3)
        ->and($array['count'])->toBe(2)
        ->and($array['node_id'])->toBe('n1')
        ->and($array['unit'])->toBe('m')
        ->and($array['color_mode'])->toBe('occupancy')
        ->and($array['tiling'])->toBe(['cell' => 10.0, 'cols' => 3, 'rows' => 2, 'origin_x' => 0.0, 'origin_y' => 0.0])
        ->and($array['envelope'])->toBe(['width' => 30.0, 'depth' => 20.0, 'height' => 5.0, 'exit_x' => 1.0, 'exit_y' => 0.0])
        ->and($array['chunks'])->toBe([
            ['col' => 0, 'row' => 0, 'count' => 1],
            ['col' => 2, 'row' => 0, 'count' => 1],
        ]);
});

it('reduce cada bin a lo mínimo: posición, tamaño, color y etiqueta', function (): void {
    $bin = sceneBuildFixture()->toArray()['bins'][0];

    expect($bin['i'])->toBe('loc-a')
        ->and($bin['lbl'])->toBe('A-01-01-A')
        ->and($bin['top'])->toBe('Microondas (SKU-1)')
        ->and($bin['x'])->toBe(1.0)
        ->and($bin['y'])->toBe(2.0)
        ->and($bin['z'])->toBe(0.0)
        ->and($bin['w'])->toBe(1.0)
        ->and($bin['d'])->toBe(1.0)
        ->and($bin['h'])->toBe(2.0)
        ->and($bin['o'])->toBe(0.5)
        ->and($bin['b'])->toBe(4)
        ->and($bin['c'])->toBe('#eab308')
        ->and($bin['cx'])->toBe(0)
        ->and($bin['cy'])->toBe(0);
});

it('colorea el bin con unidades pero sin volumen medido como lleno (bucket 6)', function (): void {
    $bins = sceneBuildFixture()->toArray()['bins'];

    expect($bins[1]['i'])->toBe('loc-b')
        ->and($bins[1]['o'])->toBeNull()
        ->and($bins[1]['b'])->toBe(6)
        ->and($bins[1]['top'])->toBeNull()
        ->and($bins[1]['cx'])->toBe(2);
});

it('filtra por chunk cuando se pide col+row (streaming, DX-001)', function (): void {
    $array = sceneBuildFixture(['col' => 2, 'row' => 0])->toArray();

    expect($array['count'])->toBe(1)
        ->and($array['chunk'])->toBe(['col' => 2, 'row' => 0])
        ->and($array['bins'][0]['i'])->toBe('loc-b')
        // el manifiesto sigue listando TODOS los chunks, no solo el pedido
        ->and($array['chunks'])->toHaveCount(2);
});

it('la forma columnar (packed) alinea arreglos paralelos para typed arrays (DX-003b)', function (): void {
    $packed = sceneBuildFixture()->toPacked();

    expect($packed['format'])->toBe('packed')
        ->and($packed['ids'])->toBe(['loc-a', 'loc-b'])
        ->and($packed['pos'])->toBe([1.0, 2.0, 0.0, 25.0, 2.0, 0.0])
        ->and($packed['dim'])->toBe([1.0, 1.0, 2.0, 1.0, 1.0, 1.0])
        ->and($packed['colors'])->toBe(['#eab308', '#dc2626'])
        ->and($packed['buckets'])->toBe([4, 6])
        ->and($packed['occ'])->toBe([0.5, null])
        ->and($packed['chunk_xy'])->toBe([0, 0, 2, 0]);
});

it('el handler construye la escena desde el query store (reusa warehouseLayout)', function (): void {
    $store = new class implements WarehouseQueryStore
    {
        public function locationsByNode(string $nodeId, ?bool $activeOnly = null, int $limit = 100, int $offset = 0): array
        {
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
            return sceneLayout();
        }

        public function warehouseLayoutAt(string $nodeId, string $at): array
        {
            return sceneLayout();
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
    };

    $view = (new GetWarehouseSceneHandler($store))->handle(new GetWarehouseScene('n1', 'occupancy', 10.0));

    expect($view)->toBeInstanceOf(WarehouseSceneView::class)
        ->and($view->toArray()['placed'])->toBe(2)
        ->and($view->toArray()['count'])->toBe(2);
});
