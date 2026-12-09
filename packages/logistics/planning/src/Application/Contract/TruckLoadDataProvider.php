<?php

declare(strict_types=1);

namespace Logistics\Planning\Application\Contract;

use Logistics\Planning\Application\ReadModel\TruckLoadData;

/**
 * Puerto de LECTURA de los datos de carga de un camión para la página 3D: la foto del cajón del vehículo
 * y los bultos del plan de un día. Lo implementa la Infrastructure leyendo flota, planes, líneas de envío y
 * catálogo (todo cross-context, de solo lectura y en lote), sin acoplar Planificación a esos esquemas.
 *
 * Devuelve null solo si el vehículo no existe; si existe pero no hay plan ese día, devuelve el cajón con
 * una lista de ítems vacía y `planExists = false`.
 */
interface TruckLoadDataProvider
{
    public function forVehicleAndDate(string $vehicleId, string $planDate): ?TruckLoadData;
}
