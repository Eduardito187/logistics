<?php

declare(strict_types=1);

namespace Logistics\Service\Domain\Contract;

use Logistics\Service\Domain\Model\ServiceOrder;
use Logistics\Service\Domain\ValueObject\ServiceOrderId;

/**
 * Puerto de persistencia del agregado ServiceOrder. La implementación vive en Infrastructure.
 */
interface ServiceOrderRepository
{
    public function nextIdentity(): ServiceOrderId;

    /**
     * Correlativo legible y único para una orden nueva (p. ej. "SVC-000123"). Nunca el UUID.
     */
    public function nextCode(): string;

    /**
     * Upsert de la orden de servicio por id (incluye su checklist de evidencia).
     */
    public function save(ServiceOrder $order): void;

    public function findById(ServiceOrderId $id): ?ServiceOrder;

    /**
     * Lista órdenes filtrando por técnico, fecha agendada (Y-m-d) y/o estado (cualquiera nullable = sin
     * filtro). `$limit`/`$offset` opcionales (null = sin recorte): bajan LIMIT/OFFSET a SQL al paginar.
     *
     * @return list<ServiceOrder>
     */
    public function listBy(
        ?string $technicianId = null,
        ?string $scheduledDate = null,
        ?string $status = null,
        ?int $limit = null,
        ?int $offset = null,
    ): array;

    /**
     * Cuenta las órdenes que cumplen los MISMOS filtros que `listBy`, para el total de la paginación.
     */
    public function countBy(
        ?string $technicianId = null,
        ?string $scheduledDate = null,
        ?string $status = null,
    ): int;
}
