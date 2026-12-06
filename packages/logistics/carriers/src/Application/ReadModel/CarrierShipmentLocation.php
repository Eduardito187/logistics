<?php

declare(strict_types=1);

namespace Logistics\Carriers\Application\ReadModel;

/**
 * Ubicación de un envío dentro de un viaje de transportista: a qué transportista está asignado y en qué
 * corredor viaja. Primitivos (no agregados): la resuelve un lector del lado de lectura (CQRS) a partir de
 * las tablas de viajes de ESTE contexto, sin importar los agregados de otros.
 */
final readonly class CarrierShipmentLocation
{
    public function __construct(
        public string $carrierId,
        public string $corridorFrom,
        public string $corridorTo,
    ) {}
}
