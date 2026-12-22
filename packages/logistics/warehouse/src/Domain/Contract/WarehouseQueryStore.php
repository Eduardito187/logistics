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
     * Ubicaciones donde está un SKU (de dónde recoger / "dónde está"), con su cantidad, la ruta física
     * legible y las coordenadas del bin (OLA VI; pueden ser null si no fue mapeada). Acota a un nodo si se
     * indica y a solo ubicaciones con stock (> 0) si `withStockOnly`.
     *
     * @return list<array{location_id: string, node_id: string, code: string, sku: string, quantity: int, zone: string, aisle: ?string, rack: ?string, bin: ?string, path_label: string, pos_x: ?float, pos_y: ?float, pos_z: ?float, dim_w: ?float, dim_d: ?float, dim_h: ?float}>
     */
    public function locationsForSku(
        string $sku,
        ?string $nodeId = null,
        bool $withStockOnly = true,
        int $limit = 100,
        int $offset = 0,
    ): array;

    /**
     * Cuenta las ubicaciones que cumplen el MISMO filtro que `locationsForSku` (sin LIMIT/OFFSET), para el
     * total de la paginación. Mismos criterios: SKU, nodo opcional y, si `withStockOnly`, solo con stock (> 0).
     */
    public function countLocationsForSku(
        string $sku,
        ?string $nodeId = null,
        bool $withStockOnly = true,
    ): int;

    /**
     * Layout espacial completo de un nodo para el gemelo 3D del admin (OLA VI, F11.2): la envolvente del
     * nodo (o null si no fue definida) y TODOS sus bins con coordenadas, capacidad y ocupación agregada.
     * Para los heatmaps (frente A2) cada bin trae además `rotation_class` (clase de rotación A/B/C por
     * velocidad de salida en los últimos 30 días; null sin salidas) y `oldest_stock_at` (fecha ISO8601 de la
     * entrada más antigua con stock vigente, para la antigüedad; null sin stock).
     *
     * @return array{layout: ?array{node_id: string, width: float, depth: float, height: float, exit_x: ?float, exit_y: ?float}, bins: list<array{location_id: string, code: string, path_label: string, zone: string, aisle: ?string, rack: ?string, bin: ?string, kind: string, pos_x: ?float, pos_y: ?float, pos_z: ?float, dim_w: ?float, dim_d: ?float, dim_h: ?float, max_weight_kg: ?float, max_volume_m3: ?float, occupied_qty: int, distinct_skus: int, used_volume_m3: ?float, rotation_class: ?string, oldest_stock_at: ?string, contents: list<array{sku: string, name: string, qty: int, l_cm: ?float, w_cm: ?float, h_cm: ?float}>}>}
     */
    public function warehouseLayout(string $nodeId): array;

    /**
     * Layout espacial de un nodo con la ocupación RECONSTRUIDA a un instante pasado (time-travel del gemelo
     * 3D, frente A2). La geometría (envolvente, pos/dim/kind de cada bin) es la VIGENTE (no está versionada);
     * solo la ocupación se reconstruye desde el ledger `warehouse_stock_movements`: por ubicación, el saldo
     * es la suma de deltas con `occurred_at` <= `$at`, y `distinct_skus` cuenta las SKUs con saldo > 0 a esa
     * fecha. En modo histórico `contents`, `rotation_class` y `oldest_stock_at` quedan vacíos/null (ver el
     * lector para el detalle de la decisión). `$at` es una marca de tiempo ISO8601.
     *
     * @return array{layout: ?array{node_id: string, width: float, depth: float, height: float, exit_x: ?float, exit_y: ?float}, bins: list<array{location_id: string, code: string, path_label: string, zone: string, aisle: ?string, rack: ?string, bin: ?string, kind: string, pos_x: ?float, pos_y: ?float, pos_z: ?float, dim_w: ?float, dim_d: ?float, dim_h: ?float, max_weight_kg: ?float, max_volume_m3: ?float, occupied_qty: int, distinct_skus: int, used_volume_m3: ?float, rotation_class: ?string, oldest_stock_at: ?string, contents: list<array{sku: string, name: string, qty: int, l_cm: ?float, w_cm: ?float, h_cm: ?float}>}>}
     */
    public function warehouseLayoutAt(string $nodeId, string $at): array;

    /**
     * Inventario de una ubicación: los SKUs ubicados ahí con su cantidad.
     *
     * @return list<array{location_id: string, code: string, sku: string, quantity: int}>
     */
    public function inventoryByLocation(string $locationId): array;

    /**
     * Plan de picking de un SKU: ubicaciones con disponible (`quantity - reserved`) > 0. Orden FEFO
     * (W-003/W-087): el lote que vence antes primero (`expires_at` ascendente, los sin vencimiento al final);
     * a igualdad, de donde más disponible hay. Acota a un nodo si se indica. Base de 3.2 para reservar/confirmar.
     * `lot`/`serial`/`expires_at` son null para el stock sin seguimiento de lote.
     *
     * @return list<array{location_id: string, node_id: string, code: string, sku: string, lot: ?string, serial: ?string, expires_at: ?string, quantity: int, reserved: int, available: int}>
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
     * Paginación por KEYSET (W-026/W-027): se recorre en páginas de `$limit` pasando en `$afterSku` el último
     * SKU de la página previa; así se evita el OFFSET profundo (caro a escala) y la truncación silenciosa del
     * tope. `$afterSku` null trae la primera página.
     *
     * @return list<array{sku: string, physical_qty: int, reserved: int}>
     */
    public function physicalOnHandByNode(string $nodeId, int $limit = 1000, ?string $afterSku = null): array;
}
