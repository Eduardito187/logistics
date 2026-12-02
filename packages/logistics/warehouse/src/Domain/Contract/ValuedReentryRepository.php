<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Contract;

use Logistics\Warehouse\Domain\Model\ValuedReentry;
use Logistics\Warehouse\Domain\ValueObject\ValuedReentryId;

/**
 * Puerto de persistencia de los reingresos valorizados (lado de ESCRITURA). La implementación vive en
 * Infrastructure.
 */
interface ValuedReentryRepository
{
    public function nextIdentity(): ValuedReentryId;

    /**
     * Upsert del reingreso por id.
     */
    public function save(ValuedReentry $reentry): void;

    public function findById(ValuedReentryId $id): ?ValuedReentry;

    /**
     * ¿Ya existe un reingreso para este origen y SKU? Clave de idempotencia del reactor: el mismo evento de
     * servicio reentregado no genera dos reingresos.
     */
    public function existsForSource(string $sourceType, string $sourceReference, string $sku): bool;

    /**
     * Reingresos PENDIENTES (aún no liquidados) de un nodo cuyo `occurred_at` cae en el período (fechas
     * `Y-m-d` inclusivas). Es lo que una liquidación consume.
     *
     * @return list<ValuedReentry>
     */
    public function findPendingByNodeAndPeriod(string $nodeId, string $periodStart, string $periodEnd): array;
}
