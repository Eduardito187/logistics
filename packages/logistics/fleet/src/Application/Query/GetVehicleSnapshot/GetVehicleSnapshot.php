<?php

declare(strict_types=1);

namespace Logistics\Fleet\Application\Query\GetVehicleSnapshot;

use Logistics\Shared\Application\Query\Query;

/**
 * Foto mínima de un vehículo por id (id, placa, estado), o null si no existe. La usa la puerta de ejecución
 * para validar que el camión puede salir a reparto y para mostrar/auditar su placa, sin tocar `fleet_vehicles`.
 */
final readonly class GetVehicleSnapshot implements Query
{
    public function __construct(
        public string $vehicleId,
    ) {}
}
