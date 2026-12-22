<?php

declare(strict_types=1);

namespace Logistics\Inventory\Domain\Contract;

/**
 * Puerto de LECTURA del inventario (lado query de CQRS). Devuelve datos ya agregados en primitivos, para
 * no cargar millones de lotes en memoria: la agregación por almacén/sku/dueño se resuelve en SQL,
 * apoyada en los índices `(warehouse_id, sku, owner_party_id)` y `(warehouse_id, sku, fulfillment_mode)`.
 *
 * La implementación vive en Infrastructure. Devuelve arrays primitivos; los ReadModels de Application los
 * envuelven. No reconstituye agregados (eso es del lado de escritura).
 */
interface StockQueryStore
{
    /**
     * Stock on-hand agregado por DUEÑO para un almacén/sku, con filtros opcionales por dueño/modo.
     *
     * @return list<array{fulfillment_mode: string, owner_party_id: ?string, available: int, reserved: int, on_hand: int, lots: int}>
     */
    public function onHandByOwner(
        string $warehouseId,
        string $sku,
        ?string $ownerPartyId = null,
        ?string $fulfillmentMode = null,
    ): array;

    /**
     * Listado paginado de lotes con filtros opcionales. Orden por id (UUID v7 = orden temporal).
     *
     * @return list<array{id: string, warehouse_id: string, sku: string, fulfillment_mode: string, owner_party_id: ?string, seller_sku_ref: ?string, available_quantity: int, reserved_quantity: int, on_hand: int, unit_cost_cents: int, currency: string, received_at: string, expires_at: ?string, goods_receipt_ref: ?string}>
     */
    public function lots(
        ?string $warehouseId = null,
        ?string $sku = null,
        ?string $ownerPartyId = null,
        ?string $fulfillmentMode = null,
        int $limit = 100,
        int $offset = 0,
    ): array;

    /**
     * Cuenta los lotes que cumplen los MISMOS filtros que `lots()`, para el total de la paginación
     * (COUNT(*) aparte, sin recorrer la tabla).
     */
    public function countLots(
        ?string $warehouseId = null,
        ?string $sku = null,
        ?string $ownerPartyId = null,
        ?string $fulfillmentMode = null,
    ): int;

    /**
     * Available-to-Promise: stock disponible (no reservado) para un almacén/sku, opcionalmente por dueño.
     */
    public function availableToPromise(
        string $warehouseId,
        string $sku,
        ?string $ownerPartyId = null,
    ): int;

    /**
     * Lotes de un almacén/sku con disponible > 0, ORDENADOS para picking según la estrategia:
     *   - 'fefo' (default): `expires_at ASC NULLS LAST, received_at ASC, id ASC` (vence primero = sale primero)
     *   - 'fifo'          : `received_at ASC, id ASC` (entra primero = sale primero)
     *
     * Deja listo el orden de consumo para que el pick real (enforcement, ola II) tome el lote correcto.
     * Devuelve el mismo shape que `lots()` (primitivos; los ReadModels los envuelven).
     *
     * @return list<array{id: string, warehouse_id: string, sku: string, fulfillment_mode: string, owner_party_id: ?string, seller_sku_ref: ?string, available_quantity: int, reserved_quantity: int, on_hand: int, unit_cost_cents: int, currency: string, received_at: string, expires_at: ?string, goods_receipt_ref: ?string}>
     */
    public function lotsForPicking(
        string $warehouseId,
        string $sku,
        string $strategy = 'fefo',
        ?string $ownerPartyId = null,
        int $limit = 100,
    ): array;

    /**
     * On-hand LÓGICO por SKU para un almacén, SUMANDO todos los dueños (propio + consignación). Base de la
     * reconciliación físico↔lógico (OLA II): el coordinador cruza esto con el on-hand FÍSICO de warehouse
     * (`ListPhysicalOnHandByNode`), donde `warehouse.node_id ≡ inventory.warehouse_id`.
     *
     * Por sku: `on_hand = SUM(available_quantity + reserved_quantity)`, `reserved = SUM(reserved_quantity)`,
     * `available = SUM(available_quantity)`; agrupado por sku y ordenado por sku. Agrega en SQL (no carga
     * lotes en memoria) para escalar a millones de lotes.
     *
     * Paginación por KEYSET sobre el sku (igual que `physicalOnHandByNode` en warehouse): `$limit` es el
     * TAMAÑO de página y `$afterSku` el cursor (último sku de la página previa; null = primera página). Así
     * el coordinador recorre TODOS los SKUs sin que un límite fijo trunque en silencio la reconciliación.
     *
     * @return list<array{sku: string, on_hand: int, reserved: int, available: int}>
     */
    public function logicalOnHandByWarehouse(string $warehouseId, int $limit = 1000, ?string $afterSku = null): array;

    /**
     * Velocidad de salida por SKU en un rango: suma de cantidades de movimientos `picked` y número de
     * movimientos, ordenado desc por salida. Base de la clasificación ABC (Pareto), que se calcula en la
     * capa Application. Opcionalmente acotado a un almacén.
     *
     * @return list<array{sku: string, outflow_qty: int, movements: int}>
     */
    public function velocity(
        ?string $warehouseId,
        \DateTimeImmutable $from,
        \DateTimeImmutable $to,
        int $limit = 500,
    ): array;

    /**
     * Serie diaria de SALIDA real de un SKU en un rango: un bucket por día (`date_trunc('day', occurred_at)`)
     * con la suma de cantidades de movimientos `picked`, ordenado por día ascendente. Es la señal cruda del
     * PRONÓSTICO DE DEMANDA (C2): el suavizado y la densificación de días sin salida se hacen en el dominio.
     *
     * Los días sin salida pueden omitirse (no hay fila): el servicio de dominio los rellena con 0. El `day`
     * viene como string (fecha o timestamp del inicio del día, según el driver) y la `qty` como entero.
     * Opcionalmente acotado a un almacén (`warehouse_id ≡ node_id`).
     *
     * @return list<array{day: string, qty: int}>
     */
    public function dailyOutflow(
        string $sku,
        ?string $warehouseId,
        \DateTimeImmutable $from,
        \DateTimeImmutable $to,
    ): array;

    /**
     * Resumen agregado del inventario para los tiles de cabecera, opcionalmente acotado a un almacén.
     *
     * Devuelve, en UNA sola query agregada sobre `inventory_lots` (apoyada en los índices por almacén):
     *   - `skus`        = número de SKUs distintos,
     *   - `on_hand`     = SUM(available_quantity + reserved_quantity),
     *   - `reserved`    = SUM(reserved_quantity),
     *   - `available`   = SUM(available_quantity),
     *   - `value_cents` = SUM(on_hand * unit_cost_cents) (dinero en centavos, int),
     *   - `currency`    = moneda representativa de los lotes (BOB por defecto si no hay lotes).
     *
     * @return array{skus: int, on_hand: int, reserved: int, available: int, value_cents: int, currency: string}
     */
    public function inventorySummary(?string $warehouseId = null): array;
}
