<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Contract;

use Logistics\Warehouse\Infrastructure\ReadModel\DbLocationNodeReader;

/**
 * Lado de LECTURA (CQRS) del nodo al que pertenece una ubicación del WMS. Lo consume el alcance por
 * ciudad/nodo del WMS de campo para derivar el nodo de una ubicación (clave natural ubicación+SKU), detrás
 * del QueryBus del propio contexto. Implementación SQL en
 * {@see DbLocationNodeReader}.
 */
interface LocationNodeReader
{
    /** Nodo al que pertenece la ubicación, o null si no se puede resolver (ubicación inexistente o sin nodo). */
    public function nodeForLocation(string $locationId): ?string;
}
