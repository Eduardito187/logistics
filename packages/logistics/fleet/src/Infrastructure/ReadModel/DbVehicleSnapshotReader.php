<?php

declare(strict_types=1);

namespace Logistics\Fleet\Infrastructure\ReadModel;

use Illuminate\Database\ConnectionInterface;
use Logistics\Fleet\Application\Contract\VehicleSnapshotReader;
use Logistics\Fleet\Application\ReadModel\VehicleSnapshotView;

/**
 * Implementación SQL (solo lectura, por el query builder) de la foto del vehículo. Lee `fleet_vehicles` en el
 * contexto dueño del esquema; no filtra por estado (eso lo decide quien consulta, igual que antes).
 */
final readonly class DbVehicleSnapshotReader implements VehicleSnapshotReader
{
    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    public function snapshot(string $vehicleId): ?VehicleSnapshotView
    {
        $row = $this->connection->table('fleet_vehicles')
            ->where('id', $vehicleId)
            ->first(['id', 'plate', 'status']);

        if ($row === null) {
            return null;
        }

        return new VehicleSnapshotView(
            id: (string) $row->id,
            plate: (string) $row->plate,
            status: (string) $row->status,
        );
    }
}
