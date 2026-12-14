<?php

declare(strict_types=1);

namespace Logistics\Fleet\Application\Contract;

use Logistics\Fleet\Application\ReadModel\VehicleSnapshotView;
use Logistics\Fleet\Infrastructure\ReadModel\DbVehicleSnapshotReader;

/**
 * Lado de LECTURA (CQRS) de la foto mínima de un vehículo (id, placa, estado), para que otras puertas no
 * lean `fleet_vehicles` directo. Implementación SQL en {@see DbVehicleSnapshotReader}.
 */
interface VehicleSnapshotReader
{
    /** Vehículo por id (id, placa, estado), o null si no existe. */
    public function snapshot(string $vehicleId): ?VehicleSnapshotView;
}
