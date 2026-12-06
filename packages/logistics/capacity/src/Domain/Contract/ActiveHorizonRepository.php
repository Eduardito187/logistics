<?php

declare(strict_types=1);

namespace Logistics\Capacity\Domain\Contract;

use Logistics\Capacity\Domain\ActiveHorizon;
use Logistics\Capacity\Domain\ValueObject\ActiveHorizonId;

/**
 * Puerto de persistencia del horizonte activo de cupos por alcance (municipio, zona o global). El dominio
 * lo define; la infraestructura (Eloquent) lo implementa. Un registro por municipio, uno por zona (eje
 * alternativo) y uno global (municipio y zona null).
 */
interface ActiveHorizonRepository
{
    public function nextIdentity(): ActiveHorizonId;

    public function save(ActiveHorizon $horizon): void;

    /**
     * El horizonte del alcance dado (municipio, o global con municipio null). Null si nunca se activó.
     */
    public function findFor(?string $municipalityId): ?ActiveHorizon;

    /**
     * El horizonte de la ZONA dada (eje alternativo al municipio). Null si esa zona nunca se activó.
     */
    public function findForZone(string $zoneId): ?ActiveHorizon;
}
