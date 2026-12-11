<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetAutoSlottingPlan;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide el plan de auto-slotting visualizado de un nodo (AI-001): sugerencias "antes/después" para adelantar
 * la mercadería de alta rotación hacia el frente de picking/muelle. Determinista, por regla sobre el layout
 * cacheado; `limit` acota las sugerencias de mayor ganancia.
 */
final readonly class GetAutoSlottingPlan implements Query
{
    public function __construct(
        public string $nodeId,
        public int $limit = 10,
    ) {}
}
