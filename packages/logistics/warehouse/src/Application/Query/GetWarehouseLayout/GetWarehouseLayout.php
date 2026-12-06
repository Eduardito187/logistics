<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetWarehouseLayout;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide el layout espacial completo de un nodo (OLA VI, F11.2): envolvente del nodo + todos sus bins con
 * coordenadas, capacidad y ocupación. Lo consume el visor 3D del admin por el QueryBus.
 */
final readonly class GetWarehouseLayout implements Query
{
    public function __construct(
        public string $nodeId,
    ) {}
}
