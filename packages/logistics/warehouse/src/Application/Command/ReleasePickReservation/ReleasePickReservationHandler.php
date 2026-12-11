<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\ReleasePickReservation;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Warehouse\Domain\Contract\LocationStockRepository;
use Logistics\Warehouse\Domain\Contract\PickReservationRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

/**
 * Libera una reserva de pick sin confirmar, persiste el saldo y publica los eventos al outbox. No asienta
 * movimiento en el ledger: la mercadería nunca dejó el estante, solo se descompromete.
 *
 * Modo IDENTIFICABLE (con `pickRef`): carga la reserva, libera su cantidad contra SU fila de inventario y la
 * marca como liberada. Idempotente: si ya se liberó, es un no-op; si se confirmó, es un conflicto.
 *
 * Modo LEGADO (sin `pickRef`): opera por clave natural (ubicación + SKU), como el endpoint actual.
 *
 * @implements CommandHandler<ReleasePickReservation>
 */
final readonly class ReleasePickReservationHandler implements CommandHandler
{
    public function __construct(
        private LocationStockRepository $stock,
        private PickReservationRepository $reservations,
        private RecordDomainEvents $recordEvents,
        private Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof ReleasePickReservation);

        if ($command->pickRef !== null) {
            $this->releaseReservation($command->pickRef);

            return;
        }

        $this->releaseLegacy($command);
    }

    /**
     * Libera una reserva identificable: usa su cantidad y su fila de inventario concreta.
     */
    private function releaseReservation(string $pickRef): void
    {
        $reservation = $this->reservations->findByPickRef($pickRef);
        if ($reservation === null) {
            throw WarehouseException::because("No existe una reserva de pick con la referencia {$pickRef}.");
        }
        if (!$reservation->isActive()) {
            if ($reservation->status()->value === 'released' || $reservation->status()->value === 'expired') {
                return; // ya liberada/vencida: no-op idempotente (el disponible ya se repuso).
            }
            throw WarehouseException::because(
                "La reserva {$pickRef} está {$reservation->status()->value}; no se puede liberar.",
            );
        }

        $stock = $this->stock->findById($reservation->locationStockId());
        if ($stock !== null) {
            $stock->releaseReservation($reservation->quantity());
            $this->stock->save($stock);
            $this->recordEvents->record($stock->releaseEvents(), 'warehouse.location_stock');
        }

        $reservation->release($this->clock->now());
        $this->reservations->save($reservation);
        $this->recordEvents->record($reservation->releaseEvents(), 'warehouse.pick_reservation');
    }

    /**
     * Liberación legada por clave natural (sin reserva identificable).
     */
    private function releaseLegacy(ReleasePickReservation $command): void
    {
        $locationId = WarehouseLocationId::fromString($command->locationId);
        $stock = $this->stock->findByLocationAndSku($locationId, trim($command->sku));
        if ($stock === null) {
            throw WarehouseException::because("El producto {$command->sku} no está ubicado en esa ubicación; ubicalo primero.");
        }

        $stock->releaseReservation($command->quantity);

        $this->stock->save($stock);
        $this->recordEvents->record($stock->releaseEvents(), 'warehouse.location_stock');
    }
}
