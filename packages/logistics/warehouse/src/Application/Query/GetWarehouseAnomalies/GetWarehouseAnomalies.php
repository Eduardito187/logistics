<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetWarehouseAnomalies;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide las anomalías de un nodo para resaltar en el gemelo 3D / mapa (AI-002). Determinista, por regla sobre
 * las métricas del layout. `zThreshold` y `staleDays` ajustan la sensibilidad; `limit` acota la lista (las
 * más graves primero). Se sanean en el handler.
 */
final readonly class GetWarehouseAnomalies implements Query
{
    public function __construct(
        public string $nodeId,
        public float $zThreshold = 2.0,
        public int $staleDays = 180,
        public int $limit = 50,
    ) {}
}
