<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetLocationNode;

use Logistics\Shared\Application\Query\Query;

/**
 * Nodo al que pertenece una ubicación del WMS, o null si no se puede resolver. Lo usa el alcance por
 * ciudad/nodo del WMS de campo para derivar el nodo de una ubicación (endpoints con clave natural
 * ubicación+SKU que no reciben nodo explícito).
 */
final readonly class GetLocationNode implements Query
{
    public function __construct(
        public string $locationId,
    ) {}
}
