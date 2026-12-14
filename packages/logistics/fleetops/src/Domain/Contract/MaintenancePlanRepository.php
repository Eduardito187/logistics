<?php

declare(strict_types=1);

namespace Logistics\FleetOps\Domain\Contract;

use Logistics\FleetOps\Domain\Model\MaintenancePlan;
use Logistics\FleetOps\Domain\ValueObject\MaintenancePlanId;

/**
 * Puerto de persistencia de planes de mantenimiento preventivo. La implementación vive en Infrastructure.
 */
interface MaintenancePlanRepository
{
    public function nextIdentity(): MaintenancePlanId;

    public function save(MaintenancePlan $plan): void;

    public function findById(MaintenancePlanId $id): ?MaintenancePlan;

    /**
     * Todos los planes (activos e inactivos), para el listado de administración.
     *
     * @return list<MaintenancePlan>
     */
    public function all(): array;

    /**
     * Planes de un vehículo concreto.
     *
     * @return list<MaintenancePlan>
     */
    public function forVehicle(string $vehicleId): array;

    /**
     * Planes con filtro opcional por vehículo, en orden determinista (por id, UUID v7).
     *
     * `$limit`/`$offset` son opcionales (null = sin recorte): bajan LIMIT/OFFSET a SQL al paginar, para no
     * materializar toda la tabla en memoria.
     *
     * @return list<MaintenancePlan>
     */
    public function filter(?string $vehicleId, ?int $limit = null, ?int $offset = null): array;

    /**
     * Cuenta los planes que cumplen el MISMO filtro que `filter`, para el total de la paginación.
     */
    public function countFilter(?string $vehicleId): int;

    /**
     * Planes activos de toda la flota (para el cálculo de vencimientos que arma el orquestador).
     *
     * @return list<MaintenancePlan>
     */
    public function allActive(): array;
}
