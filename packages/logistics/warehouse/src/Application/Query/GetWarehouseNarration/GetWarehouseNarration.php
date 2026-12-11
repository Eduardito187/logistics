<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetWarehouseNarration;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide el recorrido guiado narrado de un nodo (AI-004, "explicá este almacén/este día"): una lista de
 * paradas con cámara + texto templado (claves de plantilla + números reales). Determinista, por regla.
 */
final readonly class GetWarehouseNarration implements Query
{
    public function __construct(
        public string $nodeId,
    ) {}
}
