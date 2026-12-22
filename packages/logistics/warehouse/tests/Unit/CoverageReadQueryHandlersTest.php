<?php

declare(strict_types=1);

use Logistics\Warehouse\Application\Query\GetLocationsForSku\GetLocationsForSku;
use Logistics\Warehouse\Application\Query\GetLocationsForSku\GetLocationsForSkuHandler;
use Logistics\Warehouse\Application\Query\GetWarehouseLayout\GetWarehouseLayout;
use Logistics\Warehouse\Application\Query\GetWarehouseLayout\GetWarehouseLayoutHandler;
use Logistics\Warehouse\Application\Query\ResolveBarcode\ResolveBarcode;
use Logistics\Warehouse\Application\Query\ResolveBarcode\ResolveBarcodeHandler;
use Logistics\Warehouse\Application\ReadModel\SkuLocationView;
use Logistics\Warehouse\Application\ReadModel\WarehouseLayoutView;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;

/**
 * Cobertura de handlers de lectura del lado CQRS que seguían a 0%: ResolveBarcode, GetLocationsForSku y
 * GetWarehouseLayout. Se ejercita con un lado de lectura falso en memoria que implementa WarehouseQueryStore,
 * sin tocar base. El fake captura el código normalizado que recibe `resolveBarcode` para verificar que el
 * handler normaliza igual que el dominio (trim + mayúsculas), así el escaneo no depende de la caja.
 */
const COV_RQ_NODE = '0190a0b0-0000-7000-8000-00000000d0a1';
const COV_RQ_LOC = '0190a0b0-0000-7000-8000-00000000d0b2';

/**
 * @param list<array<string, mixed>>                                             $forSku
 * @param array{layout: ?array<string, mixed>, bins: list<array<string, mixed>>} $layout
 */
function covReadStore(array $forSku = [], ?string $barcodeSku = null, array $layout = ['layout' => null, 'bins' => []]): WarehouseQueryStore
{
    return new class($forSku, $barcodeSku, $layout) implements WarehouseQueryStore
    {
        public ?string $lastBarcode = null;

        /**
         * @param list<array<string, mixed>>                                             $forSku
         * @param array{layout: ?array<string, mixed>, bins: list<array<string, mixed>>} $layout
         */
        public function __construct(
            private array $forSku,
            private ?string $barcodeSku,
            private array $layout,
        ) {}

        public function locationsByNode(string $nodeId, ?bool $activeOnly = null, int $limit = 100, int $offset = 0): array
        {
            return [];
        }

        public function locationsForSku(string $sku, ?string $nodeId = null, bool $withStockOnly = true, int $limit = 100, int $offset = 0): array
        {
            return $this->forSku;
        }

        public function countLocationsForSku(string $sku, ?string $nodeId = null, bool $withStockOnly = true): int
        {
            return count($this->forSku);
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
            $this->lastBarcode = $barcode;

            return $this->barcodeSku;
        }

        public function cycleCounts(?string $nodeId = null, ?string $sku = null, int $limit = 100, int $offset = 0): array
        {
            return [];
        }

        public function physicalOnHandByNode(string $nodeId, int $limit = 1000, ?string $afterSku = null): array
        {
            return [];
        }

        public function warehouseLayout(string $nodeId): array
        {
            return $this->layout;
        }

        public function warehouseLayoutAt(string $nodeId, string $at): array
        {
            return ['layout' => null, 'bins' => []];
        }
    };
}

it('ResolveBarcode normaliza el código (trim + mayúsculas) antes de consultar el lado de lectura', function (): void {
    $store = covReadStore(barcodeSku: 'SKU-7');

    $sku = (new ResolveBarcodeHandler($store))->handle(new ResolveBarcode('  ean-123  '));

    expect($sku)->toBe('SKU-7')
        ->and($store->lastBarcode)->toBe('EAN-123');
});

it('ResolveBarcode devuelve null cuando el código no está mapeado', function (): void {
    $sku = (new ResolveBarcodeHandler(covReadStore()))->handle(new ResolveBarcode('UNKNOWN'));

    expect($sku)->toBeNull();
});

it('GetLocationsForSku mapea las filas a SkuLocationView', function (): void {
    $store = covReadStore(forSku: [
        [
            'location_id' => COV_RQ_LOC, 'node_id' => COV_RQ_NODE, 'code' => 'A-01-01-A', 'sku' => 'SKU-1', 'quantity' => 12,
            'zone' => 'A', 'aisle' => '01', 'rack' => '01', 'bin' => 'A', 'path_label' => 'A · 01 · 01 · A',
            'pos_x' => 1.5, 'pos_y' => 2.0, 'pos_z' => 0.0, 'dim_w' => 0.8, 'dim_d' => 1.2, 'dim_h' => 0.5,
        ],
    ]);

    /** @var list<SkuLocationView> $views */
    $views = (new GetLocationsForSkuHandler($store))->handle(new GetLocationsForSku('SKU-1', COV_RQ_NODE));

    expect($views)->toHaveCount(1)
        ->and($views[0])->toBeInstanceOf(SkuLocationView::class)
        ->and($views[0]->sku)->toBe('SKU-1')
        ->and($views[0]->quantity)->toBe(12);
});

it('GetLocationsForSku devuelve lista vacía cuando el SKU no está en ninguna ubicación', function (): void {
    $views = (new GetLocationsForSkuHandler(covReadStore()))->handle(new GetLocationsForSku('SKU-X'));

    expect($views)->toBe([]);
});

it('GetWarehouseLayout arma la envolvente del nodo y sus bins para el visor 3D', function (): void {
    $store = covReadStore(layout: [
        'layout' => ['node_id' => COV_RQ_NODE, 'width' => 40.0, 'depth' => 25.0, 'height' => 8.0, 'exit_x' => 0.0, 'exit_y' => 0.0],
        'bins' => [[
            'location_id' => COV_RQ_LOC, 'code' => 'A-01-01-A', 'path_label' => 'A · 01 · 01 · A',
            'zone' => 'A', 'aisle' => '01', 'rack' => '01', 'bin' => 'A', 'kind' => 'rack',
            'pos_x' => 1.5, 'pos_y' => 2.0, 'pos_z' => 0.0, 'dim_w' => 1.0, 'dim_d' => 1.2, 'dim_h' => 1.5,
            'max_weight_kg' => 500.0, 'max_volume_m3' => 1.8, 'occupied_qty' => 24, 'distinct_skus' => 2, 'used_volume_m3' => null,
        ]],
    ]);

    $view = (new GetWarehouseLayoutHandler($store))->handle(new GetWarehouseLayout(COV_RQ_NODE));

    expect($view)->toBeInstanceOf(WarehouseLayoutView::class)
        ->and($view->nodeId)->toBe(COV_RQ_NODE)
        ->and($view->envelope)->toBe(['width' => 40.0, 'depth' => 25.0, 'height' => 8.0, 'exit_x' => 0.0, 'exit_y' => 0.0])
        ->and($view->bins)->toHaveCount(1);
});

it('GetWarehouseLayout devuelve envolvente nula cuando el nodo no tiene layout', function (): void {
    $view = (new GetWarehouseLayoutHandler(covReadStore()))->handle(new GetWarehouseLayout(COV_RQ_NODE));

    expect($view->envelope)->toBeNull()
        ->and($view->bins)->toBe([]);
});
