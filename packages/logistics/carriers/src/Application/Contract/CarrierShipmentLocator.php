<?php

declare(strict_types=1);

namespace Logistics\Carriers\Application\Contract;

use Logistics\Carriers\Application\ReadModel\CarrierShipmentLocation;

/**
 * Lado de lectura (CQRS): a qué transportista y corredor pertenece un envío, resuelto desde los viajes de
 * ESTE contexto. Lo usa el puente que registra el COD cobrado por el tercerizado contra su liquidación,
 * cuando el evento de origen (execution.payment_collected) no trae el transportista (lo desconoce).
 *
 * La implementación (Infrastructure) consulta las tablas de viajes en SOLO lectura; si el contexto se
 * extrae a servicio, esto pasa a ser una proyección alimentada por eventos sin cambiar a quien lo consume.
 */
interface CarrierShipmentLocator
{
    /**
     * Ubicación del envío (transportista + corredor) según el viaje al que esté asignado, o null si no está
     * en ningún viaje de transportista (p. ej. era una entrega de flota propia).
     */
    public function locate(string $shipmentId): ?CarrierShipmentLocation;
}
