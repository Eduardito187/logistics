<?php

declare(strict_types=1);

use Logistics\Warehouse\Application\Query\SuggestBinForPutAway\SuggestBinForPutAway;
use Logistics\Warehouse\Application\Query\SuggestBinForPutAway\SuggestBinForPutAwayHandler;
use Logistics\Warehouse\Application\ReadModel\BinSuggestionView;
use Logistics\Warehouse\Domain\Contract\SkuProfileProvider;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;
use Logistics\Warehouse\Domain\Service\SlottingPolicy;
use Logistics\Warehouse\Domain\ValueObject\SkuProfile;

/**
 * Fila de bin para el layout del read store de prueba. Vacío por defecto (occupied_qty 0).
 *
 * @return array<string, mixed>
 */
function layoutBin(string $code, float $x, float $y, int $occupied = 0): array
{
    return [
        'location_id' => 'loc-'.$code,
        'code' => $code,
        'path_label' => 'path '.$code,
        'zone' => 'A',
        'aisle' => '01',
        'rack' => '01',
        'bin' => $code,
        'pos_x' => $x,
        'pos_y' => $y,
        'pos_z' => 0.0,
        'dim_w' => 1.0,
        'dim_d' => 1.0,
        'dim_h' => 1.0,
        'max_weight_kg' => 100.0,
        'max_volume_m3' => 10.0,
        'occupied_qty' => $occupied,
        'distinct_skus' => $occupied > 0 ? 1 : 0,
        'used_volume_m3' => null,
    ];
}

/**
 * Read store de prueba: layout (envolvente + bins), ids activos y dónde ya está el SKU, configurables.
 *
 * @param array<string, mixed>       $layout
 * @param list<array<string, mixed>> $bins
 * @param list<string>               $activeIds
 * @param list<string>               $stockingIds
 */
function suggestStore(array $layout, array $bins, array $activeIds, array $stockingIds): WarehouseQueryStore
{
    return new class($layout, $bins, $activeIds, $stockingIds) implements WarehouseQueryStore
    {
        /**
         * @param array<string, mixed>       $layout
         * @param list<array<string, mixed>> $bins
         * @param list<string>               $activeIds
         * @param list<string>               $stockingIds
         */
        public function __construct(
            private array $layout,
            private array $bins,
            private array $activeIds,
            private array $stockingIds,
        ) {}

        public function locationsByNode(string $nodeId, ?bool $activeOnly = null, int $limit = 100, int $offset = 0): array
        {
            return array_map(
                static fn (string $id): array => ['id' => $id, 'node_id' => $nodeId, 'code' => $id, 'zone' => 'A', 'aisle' => null, 'rack' => null, 'bin' => null, 'active' => true],
                $this->activeIds,
            );
        }

        public function locationsForSku(string $sku, ?string $nodeId = null, bool $withStockOnly = true, int $limit = 100, int $offset = 0): array
        {
            return array_map(
                static fn (string $id): array => ['location_id' => $id, 'node_id' => (string) $nodeId, 'code' => $id, 'sku' => $sku, 'quantity' => 1, 'zone' => 'A', 'aisle' => null, 'rack' => null, 'bin' => null, 'path_label' => 'A', 'pos_x' => null, 'pos_y' => null, 'pos_z' => null, 'dim_w' => null, 'dim_d' => null, 'dim_h' => null],
                $this->stockingIds,
            );
        }

        public function countLocationsForSku(string $sku, ?string $nodeId = null, bool $withStockOnly = true): int
        {
            return count($this->stockingIds);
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

        public function warehouseLayout(string $nodeId): array
        {
            return ['layout' => $this->layout === [] ? null : $this->layout, 'bins' => $this->bins];
        }

        public function warehouseLayoutAt(string $nodeId, string $at): array
        {
            return ['layout' => $this->layout === [] ? null : $this->layout, 'bins' => $this->bins];
        }
    };
}

/**
 * Proveedor de perfil de SKU de prueba: devuelve siempre el perfil dado.
 */
function suggestProfiles(SkuProfile $profile): SkuProfileProvider
{
    return new class($profile) implements SkuProfileProvider
    {
        public function __construct(private SkuProfile $profile) {}

        public function profileFor(string $sku, ?string $nodeId = null): SkuProfile
        {
            return $this->profile;
        }
    };
}

const SUGGEST_NODE = '0190a0b0-0000-7000-8000-0000000000aa';

$envelope = ['node_id' => SUGGEST_NODE, 'width' => 100.0, 'depth' => 100.0, 'height' => 5.0, 'exit_x' => 0.0, 'exit_y' => 0.0];

it('sugiere el bin más cercano a la salida para un SKU caliente', function () use ($envelope): void {
    $store = suggestStore(
        $envelope,
        [layoutBin('NEAR', 1.0, 1.0), layoutBin('FAR', 50.0, 50.0)],
        ['loc-NEAR', 'loc-FAR'],
        [],
    );
    $handler = new SuggestBinForPutAwayHandler($store, suggestProfiles(SkuProfile::of(SkuProfile::PRIORITY_HOT)), new SlottingPolicy);

    $result = $handler->handle(new SuggestBinForPutAway('SKU-1', SUGGEST_NODE, 1));

    expect($result)->toHaveCount(2)
        ->and($result[0])->toBeInstanceOf(BinSuggestionView::class)
        ->and($result[0]->code)->toBe('NEAR')
        ->and($result[0]->reason)->toContain('Closest to dispatch');
});

it('consolida en el bin que ya contiene el SKU aunque esté lejos', function () use ($envelope): void {
    $store = suggestStore(
        $envelope,
        [layoutBin('NEAR', 1.0, 1.0), layoutBin('FAR', 50.0, 50.0, occupied: 5)],
        ['loc-NEAR', 'loc-FAR'],
        ['loc-FAR'],
    );
    $handler = new SuggestBinForPutAwayHandler($store, suggestProfiles(SkuProfile::normal()), new SlottingPolicy);

    $result = $handler->handle(new SuggestBinForPutAway('SKU-1', SUGGEST_NODE, 1));

    expect($result[0]->code)->toBe('FAR')
        ->and($result[0]->reason)->toContain('Already stocks this SKU');
});

it('excluye los bins inactivos de la sugerencia', function () use ($envelope): void {
    $store = suggestStore(
        $envelope,
        [layoutBin('NEAR', 1.0, 1.0), layoutBin('FAR', 50.0, 50.0)],
        ['loc-FAR'], // solo FAR está activo
        [],
    );
    $handler = new SuggestBinForPutAwayHandler($store, suggestProfiles(SkuProfile::of(SkuProfile::PRIORITY_HOT)), new SlottingPolicy);

    $result = $handler->handle(new SuggestBinForPutAway('SKU-1', SUGGEST_NODE, 1));

    expect($result)->toHaveCount(1)
        ->and($result[0]->code)->toBe('FAR');
});

it('respeta el tope N de sugerencias', function () use ($envelope): void {
    $store = suggestStore(
        $envelope,
        [layoutBin('A', 1.0, 1.0), layoutBin('B', 2.0, 2.0), layoutBin('C', 3.0, 3.0)],
        ['loc-A', 'loc-B', 'loc-C'],
        [],
    );
    $handler = new SuggestBinForPutAwayHandler($store, suggestProfiles(SkuProfile::of(SkuProfile::PRIORITY_HOT)), new SlottingPolicy);

    $result = $handler->handle(new SuggestBinForPutAway('SKU-1', SUGGEST_NODE, 1, 2));

    expect($result)->toHaveCount(2);
});
