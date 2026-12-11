<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\ReleaseExpiredPickReservations;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Warehouse\Domain\Contract\LocationStockRepository;
use Logistics\Warehouse\Domain\Contract\PickReservationRepository;

/**
 * Libera las reservas de picking cuyo TTL venció (W-021): por cada reserva viva vencida, descompromete su
 * cantidad en el inventario (repone el disponible) y marca la reserva como `expired`. Idempotente y seguro
 * ante corridas en paralelo: el repositorio toma el lote con FOR UPDATE SKIP LOCKED y cada reserva sólo
 * transiciona si sigue activa. Si el inventario de una reserva ya no existe, igual se vence la reserva (para
 * que no quede colgada), de forma tolerante.
 *
 * @implements CommandHandler<ReleaseExpiredPickReservations>
 */
final readonly class ReleaseExpiredPickReservationsHandler implements CommandHandler
{
    public function __construct(
        private PickReservationRepository $reservations,
        private LocationStockRepository $stock,
        private RecordDomainEvents $recordEvents,
        private Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof ReleaseExpiredPickReservations);

        $now = $this->clock->now();
        $due = $this->reservations->dueForExpiry($now, $command->limit);

        foreach ($due as $reservation) {
            if (!$reservation->isActive()) {
                continue; // defensa: otro worker ya la resolvió.
            }

            $stock = $this->stock->findById($reservation->locationStockId());
            if ($stock !== null) {
                $stock->releaseReservation($reservation->quantity());
                $this->stock->save($stock);
                $this->recordEvents->record($stock->releaseEvents(), 'warehouse.location_stock');
            }

            $reservation->expire($now);
            $this->reservations->save($reservation);
            $this->recordEvents->record($reservation->releaseEvents(), 'warehouse.pick_reservation');
        }
    }
}
