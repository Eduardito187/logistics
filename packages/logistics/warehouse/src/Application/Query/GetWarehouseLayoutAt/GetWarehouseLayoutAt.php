<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetWarehouseLayoutAt;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide el layout espacial de un nodo con la ocupación RECONSTRUIDA a un instante pasado (time-travel del
 * gemelo 3D, frente A2). `at` es una marca de tiempo ISO8601. La geometría es la vigente; solo la ocupación
 * se reconstruye desde el ledger. Lo consume el visor 3D del admin por el QueryBus.
 */
final readonly class GetWarehouseLayoutAt implements Query
{
    public function __construct(
        public string $nodeId,
        public string $at,
    ) {}
}
