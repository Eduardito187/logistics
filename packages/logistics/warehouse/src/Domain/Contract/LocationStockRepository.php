<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Contract;

use Logistics\Warehouse\Domain\Model\LocationStock;
use Logistics\Warehouse\Domain\ValueObject\LocationStockId;
use Logistics\Warehouse\Domain\ValueObject\StockMovement;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

/**
 * Puerto de persistencia del inventario por ubicación (lado de ESCRITURA). El ledger de movimientos es
 * append-only. La implementación vive en Infrastructure.
 */
interface LocationStockRepository
{
    public function nextIdentity(): LocationStockId;

    /**
     * Upsert del inventario por id.
     */
    public function save(LocationStock $stock): void;

    public function findById(LocationStockId $id): ?LocationStock;

    /**
     * Inventario vigente de un SKU SIN seguimiento de lote en una ubicación (la fila con lote/serie nulos), o
     * null si el producto no está ubicado ahí todavía. Es el camino retrocompatible de las operaciones que no
     * manejan lote (ajuste, put-away simple).
     */
    public function findByLocationAndSku(WarehouseLocationId $locationId, string $sku): ?LocationStock;

    /**
     * Inventario vigente de un SKU en una ubicación para un LOTE/SERIE concretos (W-003/W-087), o null si esa
     * combinación no está ubicada todavía. Con lote y serie nulos equivale a `findByLocationAndSku` (la fila
     * sin seguimiento de lote). Dentro de una transacción toma el lock pesimista de la fila.
     */
    public function findByLocationSkuLotSerial(
        WarehouseLocationId $locationId,
        string $sku,
        ?string $lot,
        ?string $serial,
    ): ?LocationStock;

    /**
     * Registra un asiento en el ledger de movimientos (append-only).
     */
    public function appendMovement(StockMovement $movement): void;
}
