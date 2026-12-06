<?php

declare(strict_types=1);

namespace Logistics\Promise\Domain\Service;

use Logistics\Promise\Domain\Contract\ShipmentLocator;
use Logistics\Promise\Domain\Contract\ZoneResolver;

/**
 * Servicio de dominio que resuelve la ZONA de cobertura del cliente a partir de una coordenada explícita
 * o del propio envío (del que se lee su coordenada geocodificada). Es el análogo de CustomerLocationResolver
 * pero sobre el eje ZONA (F7-zonas), para que la reserva pueda ofrecer cupo de zona cuando corresponde.
 *
 * Precedencia: coordenada explícita > envío. PHP puro: se apoya solo en los puertos del dominio
 * (ZoneResolver hacia coverage, ShipmentLocator hacia shipments). Tolerante: si no se puede llegar a una
 * zona (punto fuera de cobertura, envío sin geocodificar o inexistente), devuelve null y el caso de uso
 * cae al eje municipio (fail-safe).
 */
final readonly class CustomerZoneResolver
{
    public function __construct(
        private ZoneResolver $zones,
        private ShipmentLocator $shipments,
    ) {}

    public function resolve(?float $latitude, ?float $longitude, ?string $shipmentId): ?string
    {
        if ($latitude !== null && $longitude !== null) {
            return $this->zones->resolve($latitude, $longitude);
        }

        if ($shipmentId !== null && trim($shipmentId) !== '') {
            $point = $this->shipments->locate($shipmentId);
            if ($point !== null) {
                return $this->zones->resolve($point['latitude'], $point['longitude']);
            }
        }

        return null;
    }
}
