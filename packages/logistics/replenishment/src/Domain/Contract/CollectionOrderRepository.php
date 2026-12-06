<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Domain\Contract;

use Logistics\Replenishment\Domain\Model\CollectionOrder;
use Logistics\Replenishment\Domain\ValueObject\CollectionOrderId;

/**
 * Puerto de persistencia de órdenes de recojo multi-origen. La implementación vive en Infrastructure.
 */
interface CollectionOrderRepository
{
    public function nextIdentity(): CollectionOrderId;

    /**
     * Reserva la próxima referencia humana correlativa (`COL-000123`). Nunca es el UUID.
     */
    public function nextReference(): string;

    /**
     * Upsert de la orden por id (la cabecera y sus puntos de recojo JSONB).
     */
    public function save(CollectionOrder $order): void;

    public function findById(CollectionOrderId $id): ?CollectionOrder;

    /**
     * @return list<CollectionOrder>
     */
    public function all(): array;

    /**
     * Lista órdenes con filtros opcionales por estado y/o nodo de consolidación.
     *
     * @return list<CollectionOrder>
     */
    public function filter(?string $status, ?string $consolidationNodeId): array;
}
