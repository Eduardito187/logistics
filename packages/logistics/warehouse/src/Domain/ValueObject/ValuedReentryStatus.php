<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

/**
 * Estado de un reingreso valorizado: `pending` (aún no consumido por ninguna liquidación) o `liquidated`
 * (ya agrupado en una liquidación de bodega). Es un ciclo de una sola vía: una vez liquidado, no vuelve.
 */
enum ValuedReentryStatus: string
{
    case Pending = 'pending';
    case Liquidated = 'liquidated';
}
