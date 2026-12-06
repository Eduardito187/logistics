<?php

declare(strict_types=1);

namespace Logistics\Promise\Infrastructure\Availability;

use DateTimeImmutable;
use Logistics\Capacity\Application\Query\CheckDispatchDay\CheckDispatchDayQuery;
use Logistics\Capacity\Application\Query\ListBucketsByDate\ListBucketsByDateQuery;
use Logistics\Capacity\Application\ReadModel\CapacityView;
use Logistics\Capacity\Application\ReadModel\DispatchDayAvailabilityView;
use Logistics\Capacity\Domain\ValueObject\CapacityUnit;
use Logistics\Promise\Domain\Contract\ZoneDispatchCalendar;
use Logistics\Promise\Domain\ValueObject\SlotCapacity;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Implementación del calendario de despacho por ZONA (eje alternativo al municipio, F7-zonas) apoyada en el
 * contexto de capacidad. Espejo de CapacityBackedMunicipalityDispatchCalendar sobre el eje zona.
 *
 * Primero valida que el día sea despachable para la zona (dentro del horizonte activo de la zona y sin
 * bloqueo global) con `CheckDispatchDayQuery(zoneId:...)`; luego pide los cupos de la zona del día con
 * `ListBucketsByDateQuery(zoneId:...)` y devuelve, en unidad de entregas y con cupo todavía disponible, el
 * cupo libre de cada franja. Así el canal nunca ve una franja de un día que dejó de ser válido para la
 * zona aunque todavía tenga cupos cargados.
 *
 * El cruce entre contextos es por el bus y por primitivos (zona string, fechas): este adaptador no importa
 * infraestructura de capacity ni su repositorio, solo sus mensajes de consulta públicos.
 */
final readonly class CapacityBackedZoneDispatchCalendar implements ZoneDispatchCalendar
{
    public function __construct(private QueryBus $queryBus) {}

    public function availableSlots(string $zoneId, DateTimeImmutable $date): array
    {
        $day = $date->setTime(0, 0, 0);

        /** @var DispatchDayAvailabilityView $availability */
        $availability = $this->queryBus->ask(new CheckDispatchDayQuery($day->format('Y-m-d'), null, $zoneId));
        if ($availability->blocked || !$availability->withinHorizon) {
            return [];
        }

        /** @var list<CapacityView> $buckets */
        $buckets = $this->queryBus->ask(new ListBucketsByDateQuery($day->format('Y-m-d'), null, $zoneId));

        $slots = [];
        foreach ($buckets as $bucket) {
            if ($bucket->zoneId !== $zoneId) {
                continue;
            }
            if ($bucket->unit !== CapacityUnit::Deliveries->value) {
                continue;
            }
            if ($bucket->available <= 0.0) {
                continue;
            }

            $slots[] = SlotCapacity::of($bucket->timeSlot, $bucket->available);
        }

        return $slots;
    }
}
