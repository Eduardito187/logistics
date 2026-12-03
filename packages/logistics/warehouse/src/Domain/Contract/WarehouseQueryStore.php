<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Contract;

/**
 * Lado de LECTURA del WMS (CQRS): agrega y filtra en SQL, apoyado en los índices de las tablas, para
 * escalar a millones de ubicaciones/filas de inventario. Devuelve primitivos; los ReadModels los envuelven.
 */
interface WarehouseQueryStore
{
    /**
     * Ubicaciones de un nodo (opcionalmente solo activas), paginadas.
     *
     * @return list<array{id: string, node_id: string, code: string, zone: string, aisle: ?string, rack: ?string, bin: ?string, active: bool}>
     */
    public function locationsByNode(
        string $nodeId,
        ?bool $activeOnly = null,
        int $limit = 100,
        int $offset = 0,
    ): array;

    /**
     * Ubicaciones donde está un SKU (de dónde recoger), con su cantidad. Acota a un nodo si se indica y a
     * solo ubicaciones con stock (> 0) si `withStockOnly`.
     *
     * @return list<array{location_id: string, node_id: string, code: string, sku: string, quantity: int}>
     */
    public function locationsForSku(
        string $sku,
        ?string $nodeId = null,
        bool $withStockOnly = true,
        int $limit = 100,
        int $offset = 0,
    ): array;

    /**
     * Inventario de una ubicación: los SKUs ubicados ahí con su cantidad.
     *
     * @return list<array{location_id: string, code: string, sku: string, quantity: int}>
     */
    public function inventoryByLocation(string $locationId): array;

    /**
     * Plan de picking de un SKU: ubicaciones con disponible (`quantity - reserved`) > 0, ordenadas por
     * disponible descendente. Acota a un nodo si se indica. Base de 3.2 para reservar/confirmar.
     *
     * @return list<array{location_id: string, node_id: string, code: string, sku: string, quantity: int, reserved: int, available: int}>
     */
    public function pickPlanForSku(
        string $sku,
        ?string $nodeId = null,
        int $limit = 100,
        int $offset = 0,
    ): array;

    /**
     * SKU al que apunta un código de barras de producto ya normalizado, o null si ese código no está
     * mapeado. Base de 3.3 (validar el escaneo del código de barras del producto).
     */
    public function resolveBarcode(string $barcode): ?string;

    /**
     * Historial de conteos cíclicos (F10.2), más reciente primero. Acota a un nodo y/o a un SKU si se
     * indican. Incluye el código legible de la ubicación (join).
     *
     * @return list<array{id: string, node_id: string, location_id: string, code: ?string, sku: string, system_quantity: int, counted_quantity: int, delta: int, counted_by: ?string, counted_at: string}>
     */
    public function cycleCounts(
        ?string $nodeId = null,
        ?string $sku = null,
        int $limit = 100,
        int $offset = 0,
    ): array;

    /**
     * Existencia FÍSICA por SKU de un nodo (F10.2): suma de la cantidad y de lo reservado sobre todas sus
     * ubicaciones, ordenada por SKU. El coordinador la cruza con el on-hand lógico de inventory.
     *
     * @return list<array{sku: string, physical_qty: int, reserved: int}>
     */
    public function physicalOnHandByNode(string $nodeId, int $limit = 1000): array;
}
