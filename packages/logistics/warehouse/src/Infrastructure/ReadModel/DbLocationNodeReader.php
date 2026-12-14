<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\ReadModel;

use Illuminate\Database\ConnectionInterface;
use Logistics\Warehouse\Application\Contract\LocationNodeReader;

/**
 * Implementación SQL (solo lectura, por el query builder) del nodo de una ubicación. Lee `warehouse_locations`
 * en el contexto dueño del esquema: mismo criterio que antes derivaba el borde HTTP del WMS de campo.
 */
final readonly class DbLocationNodeReader implements LocationNodeReader
{
    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    public function nodeForLocation(string $locationId): ?string
    {
        $nodeId = $this->connection->table('warehouse_locations')->where('id', $locationId)->value('node_id');

        return is_string($nodeId) && $nodeId !== '' ? $nodeId : null;
    }
}
