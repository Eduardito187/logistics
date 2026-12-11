<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Logistics\Warehouse\Domain\Contract\LocationStockRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\LocationStock;
use Logistics\Warehouse\Domain\ValueObject\LocationStockId;
use Logistics\Warehouse\Domain\ValueObject\StockMovement;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Mapper\LocationStockMapper;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLocationInventoryRecord;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseStockMovementRecord;

/**
 * Implementación Eloquent del repositorio de inventario por ubicación (lado de escritura). `save` es un
 * upsert por id; el ledger de movimientos es append-only.
 */
final readonly class EloquentLocationStockRepository implements LocationStockRepository
{
    public function __construct(
        private LocationStockMapper $mapper = new LocationStockMapper,
    ) {}

    public function nextIdentity(): LocationStockId
    {
        return LocationStockId::generate();
    }

    public function save(LocationStock $stock): void
    {
        $row = $this->mapper->toRow($stock);

        try {
            WarehouseLocationInventoryRecord::query()->updateOrCreate(['id' => $row['id']], $row);
        } catch (QueryException $e) {
            // Carrera de alta (W-001/W-075): dos put-away/locate concurrentes del mismo (ubicación, SKU)
            // chocan contra el índice único `(location_id, sku)`. Se traduce la violación de unicidad a una
            // excepción de dominio (RFC 7807 422) en vez de dejar escapar un PDOException crudo (500).
            if ($this->isUniqueViolation($e)) {
                throw WarehouseException::because(
                    "El producto {$stock->sku()} ya está ubicado en esa ubicación; ajustá su cantidad.",
                );
            }
            throw $e;
        }
    }

    public function findById(LocationStockId $id): ?LocationStock
    {
        $query = WarehouseLocationInventoryRecord::query()->whereKey($id->toString());
        $this->lockWhenInTransaction($query);

        $record = $query->first();

        return $record instanceof WarehouseLocationInventoryRecord ? $this->mapper->toDomain($record) : null;
    }

    public function findByLocationAndSku(WarehouseLocationId $locationId, string $sku): ?LocationStock
    {
        // Retrocompatible: la fila SIN seguimiento de lote (lote/serie nulos) del par (ubicación, SKU).
        return $this->findByLocationSkuLotSerial($locationId, $sku, null, null);
    }

    public function findByLocationSkuLotSerial(
        WarehouseLocationId $locationId,
        string $sku,
        ?string $lot,
        ?string $serial,
    ): ?LocationStock {
        $query = WarehouseLocationInventoryRecord::query()
            ->where('location_id', $locationId->toString())
            ->where('sku', trim($sku));

        // El lote/serie forman parte de la clave: null se compara con IS NULL (la fila sin seguimiento).
        $lot = $this->normalizeLot($lot);
        $serial = $this->normalizeLot($serial);
        $lot === null ? $query->whereNull('lot') : $query->where('lot', $lot);
        $serial === null ? $query->whereNull('serial') : $query->where('serial', $serial);

        $this->lockWhenInTransaction($query);

        $record = $query->first();

        return $record instanceof WarehouseLocationInventoryRecord ? $this->mapper->toDomain($record) : null;
    }

    public function appendMovement(StockMovement $movement): void
    {
        WarehouseStockMovementRecord::query()->create([
            'id' => LocationStockId::generate()->toString(),
            'location_stock_id' => $movement->locationStockId->toString(),
            'location_id' => $movement->locationId->toString(),
            'node_id' => $movement->nodeId,
            'sku' => $movement->sku,
            'lot' => $movement->lot,
            'serial' => $movement->serial,
            'expires_at' => $movement->expiresAt?->format('Y-m-d'),
            'delta' => $movement->delta,
            'reason' => $movement->reason,
            'ref' => $movement->ref,
            'occurred_at' => $movement->occurredAt->format('Y-m-d H:i:sP'),
        ]);
    }

    /**
     * Toma el lock pesimista de la(s) fila(s) (`SELECT ... FOR UPDATE`) SÓLO si la carga ocurre dentro de una
     * transacción (el TransactionalCommandBus abre una por dispatch). Así dos comandos concurrentes que mutan
     * la misma fila —reserve, confirmPick, releaseReservation, adjust, put-away, transfer— se serializan y no
     * pierden actualizaciones (lost update bajo READ COMMITTED, W-001/W-033). Fuera de transacción no bloquea.
     *
     * @param Builder<WarehouseLocationInventoryRecord> $query
     */
    private function lockWhenInTransaction($query): void
    {
        if ($query->getQuery()->getConnection()->transactionLevel() > 0) {
            $query->lockForUpdate();
        }
    }

    /**
     * Normaliza un lote/serie igual que el dominio: trim y cadena vacía → null (stock sin seguimiento).
     */
    private function normalizeLot(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * ¿La excepción de consulta es una violación de unicidad de PostgreSQL? SQLSTATE 23505 =
     * `unique_violation`; `getCode()` lo expone como string heredado del PDOException subyacente.
     */
    private function isUniqueViolation(QueryException $e): bool
    {
        return (string) $e->getCode() === '23505';
    }
}
