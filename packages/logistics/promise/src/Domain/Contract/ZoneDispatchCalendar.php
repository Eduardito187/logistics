<?php

declare(strict_types=1);

namespace Logistics\Promise\Domain\Contract;

use DateTimeImmutable;
use Logistics\Promise\Domain\ValueObject\SlotCapacity;

/**
 * Puerto hacia el contexto de capacidad para el calendario de despacho por ZONA (eje alternativo al
 * municipio, F7-zonas): dado una zona y una fecha, devuelve el cupo libre de cada franja (etiqueta +
 * entregas disponibles) de ESA zona.
 *
 * Es el análogo de MunicipalityDispatchCalendar pero sobre el eje zona. Solo devuelve franjas de un día
 * DESPACHABLE para la zona (dentro de su horizonte activo y sin bloqueo global): esa regla la aplica
 * Infrastructure contra capacity. El cruce es por el bus y por primitivos; el dominio no importa
 * `logistics/capacity`.
 */
interface ZoneDispatchCalendar
{
    /**
     * Cupo libre por franja de la zona en la fecha dada. Lista vacía si el día no es despachable para la
     * zona o no hay cupo de zona con disponibilidad.
     *
     * @return list<SlotCapacity>
     */
    public function availableSlots(string $zoneId, DateTimeImmutable $date): array;
}
