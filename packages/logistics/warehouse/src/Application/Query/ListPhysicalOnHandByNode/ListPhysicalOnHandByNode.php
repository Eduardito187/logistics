<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\ListPhysicalOnHandByNode;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide la existencia FÍSICA por SKU de un nodo (suma de cantidad y reservado sobre todas sus ubicaciones).
 * La consume el coordinador por el QueryBus para cruzarla con el on-hand lógico de inventory y reconciliar.
 */
final readonly class ListPhysicalOnHandByNode implements Query
{
    public function __construct(
        public string $nodeId,
        public int $limit = 1000,
    ) {}
}
