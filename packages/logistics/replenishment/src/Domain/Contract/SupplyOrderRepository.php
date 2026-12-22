<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Domain\Contract;

use Logistics\Replenishment\Domain\Model\SupplyOrder;
use Logistics\Replenishment\Domain\ValueObject\SupplyOrderId;

/**
 * Puerto de persistencia de órdenes de abastecimiento. La implementación vive en Infrastructure.
 */
interface SupplyOrderRepository
{
    public function nextIdentity(): SupplyOrderId;

    /**
     * Reserva la próxima referencia humana correlativa (`REP-000123`). Nunca es el UUID.
     */
    public function nextReference(): string;

    /**
     * Upsert de la orden por id (la cabecera y sus líneas JSONB).
     */
    public function save(SupplyOrder $order): void;

    public function findById(SupplyOrderId $id): ?SupplyOrder;

    /**
     * @return list<SupplyOrder>
     */
    public function all(): array;

    /**
     * Lista órdenes con filtros opcionales por estado y/o nodo de origen.
     *
     * `$limit`/`$offset` son opcionales (null = sin recorte): bajan LIMIT/OFFSET a SQL al paginar, para no
     * materializar toda la tabla en memoria.
     *
     * @return list<SupplyOrder>
     */
    public function filter(?string $status, ?string $originNodeId, ?int $limit = null, ?int $offset = null): array;

    /**
     * Cuenta las órdenes que cumplen los MISMOS filtros que `filter`, para el total de la paginación.
     */
    public function countFilter(?string $status, ?string $originNodeId): int;

    /**
     * SKUs que YA tienen una orden en BORRADOR abierta hacia un nodo destino, creada en la fecha dada
     * (Y-m-d). Lo usa la auto-reposición para ser idempotente: no genera un segundo borrador del mismo
     * SKU al mismo destino el mismo día. Los SKU vienen normalizados en mayúsculas (como en las líneas).
     *
     * @return list<string>
     */
    public function openDraftSkusForDestinationOn(string $destinationNodeId, string $date): array;
}
