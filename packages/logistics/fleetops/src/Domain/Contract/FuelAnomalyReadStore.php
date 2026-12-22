<?php

declare(strict_types=1);

namespace Logistics\FleetOps\Domain\Contract;

use DateTimeImmutable;
use Logistics\FleetOps\Domain\Service\FuelAnomalyScanner;

/**
 * Puerto de LECTURA de la serie de cargas de combustible por vehículo, pensado para el detector de anomalías
 * (C4). Devuelve primitivos ya agrupados por vehículo (con la capacidad del tanque del perfil, si existe)
 * para que el escáner de dominio {@see FuelAnomalyScanner} corra sin tocar
 * la base. La implementación (SQL) vive en Infrastructure.
 */
interface FuelAnomalyReadStore
{
    /**
     * Serie de cargas de TODOS los vehículos con cargas en la ventana (o todas, si `$since` es null),
     * agrupadas por vehículo y ordenadas por fecha ascendente. Base del barrido masivo del comando.
     *
     * @return list<array{vehicle_id: string, tank_liters: float|null, refuels: list<array{refuel_id: string, odometer_km: int|null, liters: float, full_tank: bool, refueled_at: string}>}>
     */
    public function allSeries(?DateTimeImmutable $since = null): array;

    /**
     * Serie de un solo vehículo (misma forma que un elemento de `allSeries`); null si no tiene cargas en la
     * ventana. Base de la consulta puntual por vehículo.
     *
     * @return array{vehicle_id: string, tank_liters: float|null, refuels: list<array{refuel_id: string, odometer_km: int|null, liters: float, full_tank: bool, refueled_at: string}>}|null
     */
    public function seriesForVehicle(string $vehicleId, ?DateTimeImmutable $since = null): ?array;
}
