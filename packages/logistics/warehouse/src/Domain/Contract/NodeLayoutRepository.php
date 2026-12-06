<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Contract;

use Logistics\Warehouse\Domain\ValueObject\NodeLayout;

/**
 * Puerto de persistencia de la envolvente espacial de un nodo (OLA VI, F11.1). Un layout por nodo: `save`
 * es un upsert por `nodeId`. La implementación vive en Infrastructure.
 */
interface NodeLayoutRepository
{
    /**
     * Upsert del layout del nodo (reemplaza el existente, si lo hay).
     */
    public function save(NodeLayout $layout): void;

    public function findByNode(string $nodeId): ?NodeLayout;
}
