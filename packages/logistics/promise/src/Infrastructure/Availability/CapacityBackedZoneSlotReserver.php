<?php

declare(strict_types=1);

namespace Logistics\Promise\Infrastructure\Availability;

use Logistics\Capacity\Application\Command\ConsumeCapacity\ConsumeCapacityCommand;
use Logistics\Capacity\Application\Command\ReleaseCapacity\ReleaseCapacityCommand;
use Logistics\Capacity\Domain\Exception\CapacityException;
use Logistics\Capacity\Domain\ValueObject\CapacityUnit;
use Logistics\Promise\Domain\Contract\ZoneSlotReserver;
use Logistics\Promise\Domain\ValueObject\DeliverySlot;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Implementación del puerto de reserva de cupo por ZONA (eje alternativo al municipio, F7-zonas) apoyada en
 * el contexto de capacidad. Espejo de CapacityBackedMunicipalitySlotReserver pero despachando
 * ConsumeCapacity/ReleaseCapacity con `zoneId:` en vez de `municipalityId:`.
 *
 * Reservar consume UNA entrega del cupo de la zona para esa fecha y franja (lock pesimista en capacity),
 * dentro de la MISMA transacción que abrió el CommandBus; liberar la devuelve. reserve() traduce el
 * agotamiento (o la inexistencia del cupo de zona) a `false` para que el dominio decida (y caiga al eje
 * municipio si corresponde). El cruce es por el bus y por primitivos; no se importa infraestructura de
 * capacity.
 */
final readonly class CapacityBackedZoneSlotReserver implements ZoneSlotReserver
{
    /** Cada reserva de promesa toma una unidad de entrega del cupo. */
    private const float ONE_DELIVERY = 1.0;

    public function __construct(private CommandBus $commandBus) {}

    public function reserve(string $zoneId, DeliverySlot $slot): bool
    {
        try {
            $this->commandBus->dispatch(new ConsumeCapacityCommand(
                nodeId: null,
                zoneId: $zoneId,
                date: $slot->dateString(),
                timeSlot: $slot->timeSlot,
                unit: CapacityUnit::Deliveries->value,
                amount: self::ONE_DELIVERY,
                municipalityId: null,
            ));

            return true;
        } catch (CapacityException) {
            // Cupo de zona agotado o inexistente para esa fecha/franja (o día no despachable): no hay
            // reserva. El savepoint del dispatch anidado ya revirtió cualquier cambio parcial.
            return false;
        }
    }

    public function release(string $zoneId, DeliverySlot $slot): void
    {
        try {
            $this->commandBus->dispatch(new ReleaseCapacityCommand(
                nodeId: null,
                zoneId: $zoneId,
                date: $slot->dateString(),
                timeSlot: $slot->timeSlot,
                unit: CapacityUnit::Deliveries->value,
                amount: self::ONE_DELIVERY,
                municipalityId: null,
            ));
        } catch (CapacityException) {
            // Liberar es best-effort: si el cupo de zona ya no existe, no hay nada que devolver.
        }
    }
}
