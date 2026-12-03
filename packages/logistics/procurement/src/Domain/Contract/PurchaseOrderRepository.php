<?php

declare(strict_types=1);

namespace Logistics\Procurement\Domain\Contract;

use Logistics\Procurement\Domain\Model\PurchaseOrder;
use Logistics\Procurement\Domain\ValueObject\PurchaseOrderId;

/**
 * Puerto de persistencia de órdenes de compra. La implementación vive en Infrastructure.
 */
interface PurchaseOrderRepository
{
    public function nextIdentity(): PurchaseOrderId;

    /**
     * Reserva el próximo número humano correlativo de orden (`PO-000123`). Nunca es el UUID.
     */
    public function nextNumber(): string;

    /**
     * Upsert de la orden por id (la cabecera y sus líneas JSONB).
     */
    public function save(PurchaseOrder $order): void;

    public function findById(PurchaseOrderId $id): ?PurchaseOrder;

    /**
     * @return list<PurchaseOrder>
     */
    public function all(): array;

    /**
     * Lista órdenes con filtros opcionales por estado y/o proveedor.
     *
     * @return list<PurchaseOrder>
     */
    public function filter(?string $status, ?string $supplierId): array;
}
