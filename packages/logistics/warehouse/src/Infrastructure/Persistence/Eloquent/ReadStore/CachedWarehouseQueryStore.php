<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\ReadStore;

use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;
use Logistics\Warehouse\Infrastructure\ReadModel\WarehouseLayoutCache;
use Throwable;

/**
 * Decorador CACHEADO del lado de lectura del WMS (W-068): sirve el layout 3D del nodo desde Valkey y solo
 * delega en el store en vivo cuando la entrada no existe o toca refrescarla. El resto de las lecturas pasan
 * directo al store interno (no se cachean acá).
 *
 * Seguro por defecto y DEGRADABLE:
 * - Si el caché está deshabilitado por config, lee siempre en vivo.
 * - Si el caché falla (Valkey caído, entrada corrupta) NO se cae el visor: se reporta y se lee en vivo. Si lo
 *   que falló fue la base, esa segunda lectura vuelve a lanzar y el error sigue su curso normal.
 * - Cachea la FORMA PRIMITIVA del layout (array), nunca el objeto de dominio (regla 7). La invalidación por
 *   evento la hace el observador del outbox, no este store.
 */
final readonly class CachedWarehouseQueryStore implements WarehouseQueryStore
{
    public function __construct(
        private WarehouseQueryStore $inner,
        private WarehouseLayoutCache $cache,
    ) {}

    public function warehouseLayout(string $nodeId): array
    {
        if (!$this->cache->enabled()) {
            return $this->inner->warehouseLayout($nodeId);
        }

        try {
            return $this->cache->remember($nodeId, fn (): array => $this->inner->warehouseLayout($nodeId));
        } catch (Throwable $e) {
            report($e);

            return $this->inner->warehouseLayout($nodeId);
        }
    }

    public function locationsByNode(
        string $nodeId,
        ?bool $activeOnly = null,
        int $limit = 100,
        int $offset = 0,
    ): array {
        return $this->inner->locationsByNode($nodeId, $activeOnly, $limit, $offset);
    }

    public function locationsForSku(
        string $sku,
        ?string $nodeId = null,
        bool $withStockOnly = true,
        int $limit = 100,
        int $offset = 0,
    ): array {
        return $this->inner->locationsForSku($sku, $nodeId, $withStockOnly, $limit, $offset);
    }

    public function countLocationsForSku(
        string $sku,
        ?string $nodeId = null,
        bool $withStockOnly = true,
    ): int {
        return $this->inner->countLocationsForSku($sku, $nodeId, $withStockOnly);
    }

    public function warehouseLayoutAt(string $nodeId, string $at): array
    {
        return $this->inner->warehouseLayoutAt($nodeId, $at);
    }

    public function inventoryByLocation(string $locationId): array
    {
        return $this->inner->inventoryByLocation($locationId);
    }

    public function pickPlanForSku(
        string $sku,
        ?string $nodeId = null,
        int $limit = 100,
        int $offset = 0,
    ): array {
        return $this->inner->pickPlanForSku($sku, $nodeId, $limit, $offset);
    }

    public function resolveBarcode(string $barcode): ?string
    {
        return $this->inner->resolveBarcode($barcode);
    }

    public function cycleCounts(
        ?string $nodeId = null,
        ?string $sku = null,
        int $limit = 100,
        int $offset = 0,
    ): array {
        return $this->inner->cycleCounts($nodeId, $sku, $limit, $offset);
    }

    public function physicalOnHandByNode(string $nodeId, int $limit = 1000, ?string $afterSku = null): array
    {
        return $this->inner->physicalOnHandByNode($nodeId, $limit, $afterSku);
    }
}
