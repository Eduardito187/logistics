<?php

declare(strict_types=1);

namespace Logistics\Promise\Infrastructure\Coverage;

use Logistics\Coverage\Application\Query\ResolveZoneForPoint;
use Logistics\Coverage\Application\ReadModel\ZoneView;
use Logistics\Promise\Domain\Contract\ZoneResolver;
use Logistics\Shared\Application\Query\QueryBus;
use Throwable;

/**
 * Implementación del puerto de resolución de ZONA apoyada en el contexto de cobertura.
 *
 * Traduce una coordenada (lat/lng) a la zona que la contiene preguntando por el QueryBus a la consulta
 * pública `ResolveZoneForPoint` de `logistics/coverage` (PostGIS, ST_Contains). El cruce es de solo lectura
 * y por el bus; promise no agrega dependencia composer a coverage. El día que coverage se extraiga a un
 * microservicio, este adaptador pasa a llamar su API sin tocar el dominio de promise.
 *
 * Tolerante: una coordenada fuera de cobertura (o cualquier fallo de la consulta) se traduce a "zona
 * desconocida" (null); el caso de uso cae al eje municipio (fail-safe), nunca a un 500.
 */
final readonly class CoverageBackedZoneResolver implements ZoneResolver
{
    public function __construct(private QueryBus $queryBus) {}

    public function resolve(float $latitude, float $longitude): ?string
    {
        try {
            /** @var ZoneView|null $zone */
            $zone = $this->queryBus->ask(new ResolveZoneForPoint($latitude, $longitude));

            return $zone?->id;
        } catch (Throwable) {
            return null;
        }
    }
}
