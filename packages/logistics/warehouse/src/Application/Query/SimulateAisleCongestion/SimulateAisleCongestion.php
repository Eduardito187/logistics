<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\SimulateAisleCongestion;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide la simulación de congestión de pasillos y muelle de un nodo (AI-003). ESTIMACIÓN determinista por
 * regla, no un pronóstico. `profile` es el perfil de demanda por ventana horaria ({window, multiplier});
 * vacío usa el perfil por defecto del simulador. `dockDoors` = puertas de muelle para el cuello de botella.
 */
final readonly class SimulateAisleCongestion implements Query
{
    /**
     * @param list<array{window: string, multiplier: float}> $profile
     */
    public function __construct(
        public string $nodeId,
        public array $profile = [],
        public int $dockDoors = 2,
        public int $limit = 50,
    ) {}
}
