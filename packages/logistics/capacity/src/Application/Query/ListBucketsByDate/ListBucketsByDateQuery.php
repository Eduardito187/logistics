<?php

declare(strict_types=1);

namespace Logistics\Capacity\Application\Query\ListBucketsByDate;

use Logistics\Shared\Application\Query\Query;

/**
 * Lista los cupos de una fecha. Sin filtro, trae todos los scopes de ese día; con municipio, solo los
 * cupos de ese municipio (el eje principal del calendario operativo); con zona, solo los cupos de esa
 * zona (eje alternativo). Municipio y zona son excluyentes: si vienen ambos, manda el municipio.
 */
final readonly class ListBucketsByDateQuery implements Query
{
    public function __construct(
        public string $date,
        public ?string $municipalityId = null,
        public ?string $zoneId = null,
    ) {}
}
