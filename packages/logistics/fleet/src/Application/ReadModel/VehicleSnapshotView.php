<?php

declare(strict_types=1);

namespace Logistics\Fleet\Application\ReadModel;

/**
 * Foto mínima de un vehículo de flota (id, placa, estado) que necesita otra puerta (ejecución) para decidir
 * si puede salir a reparto y para mostrar su placa, sin leer el esquema de `fleet_vehicles` directo (meta
 * «extraíble a microservicio»). La política de qué estado es «operativo» la conserva quien consulta.
 */
final readonly class VehicleSnapshotView
{
    public function __construct(
        public string $id,
        public string $plate,
        public string $status,
    ) {}
}
