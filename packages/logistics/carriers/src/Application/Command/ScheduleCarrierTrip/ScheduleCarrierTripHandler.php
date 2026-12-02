<?php

declare(strict_types=1);

namespace Logistics\Carriers\Application\Command\ScheduleCarrierTrip;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Logistics\Capacity\Application\Contract\ShiftCatalog;
use Logistics\Carriers\Application\Contract\CarrierServiceShifts;
use Logistics\Carriers\Application\Service\ShipmentLoadGuard;
use Logistics\Carriers\Domain\Contract\CarrierRepository;
use Logistics\Carriers\Domain\Contract\CarrierTripRepository;
use Logistics\Carriers\Domain\Exception\CarriersException;
use Logistics\Carriers\Domain\Model\CarrierTrip;
use Logistics\Carriers\Domain\ValueObject\CarrierId;
use Logistics\Carriers\Domain\ValueObject\CarrierStatus;
use Logistics\Carriers\Domain\ValueObject\CarrierTripId;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Programa un viaje: valida que el transportista exista y esté activo, que los envíos existan y no estén
 * en otro viaje vigente; si llega municipio destino + turno, valida la ventana del tercero (OLA 2.3,
 * fail-open); persiste y publica sus eventos al outbox (misma transacción, bus transaccional).
 *
 * @implements CommandHandler<ScheduleCarrierTrip>
 */
final readonly class ScheduleCarrierTripHandler implements CommandHandler
{
    public function __construct(
        private CarrierTripRepository $trips,
        private CarrierRepository $carriers,
        private ShipmentLoadGuard $loadGuard,
        private RecordDomainEvents $recordEvents,
        private CarrierServiceShifts $serviceShifts,
        private ShiftCatalog $shiftCatalog,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof ScheduleCarrierTrip);

        $carrier = $this->carriers->findById(CarrierId::fromString($command->carrierId));
        if ($carrier === null) {
            throw CarriersException::because("No existe el transportista {$command->carrierId}.");
        }
        if ($carrier->status() !== CarrierStatus::Active) {
            throw CarriersException::because('No se puede programar un viaje para un transportista suspendido.');
        }

        try {
            $scheduledAt = new DateTimeImmutable($command->scheduledAt);
        } catch (Exception) {
            throw CarriersException::because("Fecha programada inválida: {$command->scheduledAt}.");
        }

        $this->assertWithinCarrierShift(
            $carrier->id()->toString(),
            $command->destinationMunicipality,
            $command->shiftId,
            $scheduledAt,
        );

        $id = $command->tripId !== null && $command->tripId !== ''
            ? CarrierTripId::fromString($command->tripId)
            : $this->trips->nextIdentity();

        $trip = CarrierTrip::schedule(
            $id,
            $carrier->id()->toString(),
            $command->corridorFrom,
            $command->corridorTo,
            $scheduledAt,
            $command->reference,
            $command->shipmentIds,
        );

        $this->loadGuard->assertLoadable($trip->shipmentIds(), $id);

        $this->trips->save($trip);

        $this->recordEvents->record($trip->releaseEvents(), 'carriers.carrier_trip');
    }

    /**
     * Valida que la salida caiga dentro del turno que el transportista atiende en el municipio destino.
     * FAIL-OPEN: sin municipio, sin turnos configurados para ese municipio, sin turno elegido o sin ese
     * turno en el catálogo, NO bloquea (comportamiento actual intacto). Solo bloquea si el transportista
     * tiene turnos para el municipio, se eligió uno que NO atiende, o la salida cae fuera de su ventana.
     */
    private function assertWithinCarrierShift(
        string $carrierId,
        ?string $municipality,
        ?string $shiftId,
        DateTimeImmutable $scheduledAt,
    ): void {
        if ($municipality === null || trim($municipality) === '') {
            return;
        }
        $municipality = trim($municipality);

        $configured = $this->serviceShifts->shiftIdsFor($carrierId, $municipality);
        if ($configured === []) {
            return;
        }

        if ($shiftId === null || trim($shiftId) === '') {
            return;
        }
        $shiftId = trim($shiftId);

        if (!in_array($shiftId, $configured, true)) {
            throw CarriersException::because("El transportista no atiende el turno {$shiftId} en {$municipality}.");
        }

        $shift = $this->shiftCatalog->findShift($municipality, 'carrier', $shiftId);
        if ($shift === null) {
            return;
        }

        if (!self::withinWindow($scheduledAt, $shift->startsAt, $shift->endsAt)) {
            throw CarriersException::because(
                "La salida {$scheduledAt->format('H:i')} está fuera del turno {$shift->name} "
                ."({$shift->startsAt}–{$shift->endsAt}) en {$municipality}.",
            );
        }
    }

    /**
     * ¿El instante cae dentro de la ventana HH:MM–HH:MM (hora local de la app)? Soporta ventanas que cruzan
     * la medianoche. Si algún extremo no es un HH:MM válido, devuelve true (fail-open).
     */
    private static function withinWindow(DateTimeImmutable $at, string $startsAt, string $endsAt): bool
    {
        $local = $at->setTimezone(new DateTimeZone(date_default_timezone_get()));
        $minutes = ((int) $local->format('H')) * 60 + (int) $local->format('i');

        $start = self::toMinutes($startsAt);
        $end = self::toMinutes($endsAt);
        if ($start === null || $end === null) {
            return true;
        }

        if ($start <= $end) {
            return $minutes >= $start && $minutes <= $end;
        }

        // Ventana nocturna (cruza la medianoche).
        return $minutes >= $start || $minutes <= $end;
    }

    /**
     * Convierte "HH:MM" a minutos del día; null si el formato no es válido.
     */
    private static function toMinutes(string $time): ?int
    {
        if (preg_match('/^(\d{1,2}):(\d{2})$/', trim($time), $m) !== 1) {
            return null;
        }
        $hours = (int) $m[1];
        $mins = (int) $m[2];
        if ($hours > 23 || $mins > 59) {
            return null;
        }

        return $hours * 60 + $mins;
    }
}
