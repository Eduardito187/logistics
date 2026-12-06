<?php

declare(strict_types=1);

namespace Logistics\Execution\Application\Command\BuildCollectionRoute;

use Logistics\Shared\Application\Command\Command;

/**
 * Pide armar una ruta de RECOJO (casuística de abastecimiento / logística inversa): el camión pasa por una
 * lista de comercios de origen a levantar mercadería y la consolida en un nodo destino. La ruta queda con
 * una parada `pickup` por comercio, en orden, más una parada final de consolidación (`delivery`) en
 * `consolidationNodeId`.
 *
 * Primitiva mínima aditiva: reutiliza el agregado VehicleRoute. Idempotente por vehículo + día (una ruta
 * abierta por camión y día, igual que AssembleDailyRoute).
 */
final readonly class BuildCollectionRoute implements Command
{
    /**
     * @param list<array{node_id: string, lat?: float|null, lng?: float|null, address?: string|null}> $pickups
     * @param array{lat?: float|null, lng?: float|null}|null                                          $consolidationGeo
     */
    public function __construct(
        public string $vehicleId,
        public string $date,
        public array $pickups,
        public string $consolidationNodeId,
        public ?array $consolidationGeo = null,
    ) {}
}
