<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\ConfirmPick;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Warehouse\Domain\Contract\LocationStockRepository;
use Logistics\Warehouse\Domain\Contract\PickReservationRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\LocationStock;
use Logistics\Warehouse\Domain\ValueObject\StockMovement;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

/**
 * Confirma un pick: la cantidad reservada deja físicamente la ubicación. Baja la reserva y la cantidad
 * vigente, asienta el movimiento NEGATIVO en el ledger con motivo 'pick' (la salida real del estante) y
 * publica los eventos al outbox.
 *
 * Modo IDENTIFICABLE (con `pickRef`): carga la reserva, confirma su cantidad contra SU fila de inventario y
 * marca la reserva como confirmada. Idempotente: si la reserva ya está confirmada, es un no-op; si ya se
 * liberó/venció, es un conflicto.
 *
 * Modo LEGADO (sin `pickRef`): opera por clave natural (ubicación + SKU), como el endpoint actual.
 *
 * @implements CommandHandler<ConfirmPick>
 */
final readonly class ConfirmPickHandler implements CommandHandler
{
    public function __construct(
        private LocationStockRepository $stock,
        private PickReservationRepository $reservations,
        private RecordDomainEvents $recordEvents,
        private Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof ConfirmPick);

        if ($command->pickRef !== null) {
            $this->confirmReservation($command->pickRef);

            return;
        }

        $this->confirmLegacy($command);
    }

    /**
     * Confirma una reserva identificable: usa su cantidad y su fila de inventario concreta.
     */
    private function confirmReservation(string $pickRef): void
    {
        $reservation = $this->reservations->findByPickRef($pickRef);
        if ($reservation === null) {
            throw WarehouseException::because("No existe una reserva de pick con la referencia {$pickRef}.");
        }
        if (!$reservation->isActive()) {
            if ($reservation->status()->value === 'confirmed') {
                return; // ya confirmado: no-op idempotente.
            }
            throw WarehouseException::because(
                "La reserva {$pickRef} está {$reservation->status()->value}; no se puede confirmar.",
            );
        }

        $stock = $this->stock->findById($reservation->locationStockId());
        if ($stock === null) {
            throw WarehouseException::because('El inventario de la reserva ya no existe; no se puede confirmar.');
        }

        $qty = $reservation->quantity();
        $stock->confirmPick($qty);

        $this->stock->save($stock);
        $this->appendPickMovement($stock, $qty, $pickRef);

        $reservation->confirm($this->clock->now());
        $this->reservations->save($reservation);

        $this->recordEvents->record($stock->releaseEvents(), 'warehouse.location_stock');
        $this->recordEvents->record($reservation->releaseEvents(), 'warehouse.pick_reservation');
    }

    /**
     * Confirmación legada por clave natural (sin reserva identificable).
     */
    private function confirmLegacy(ConfirmPick $command): void
    {
        $locationId = WarehouseLocationId::fromString($command->locationId);
        $stock = $this->stock->findByLocationAndSku($locationId, trim($command->sku));
        if ($stock === null) {
            throw WarehouseException::because("El producto {$command->sku} no está ubicado en esa ubicación; ubicalo primero.");
        }

        $stock->confirmPick($command->quantity);

        $this->stock->save($stock);
        $this->appendPickMovement($stock, $command->quantity, null);

        $this->recordEvents->record($stock->releaseEvents(), 'warehouse.location_stock');
    }

    /**
     * Asienta en el ledger la salida negativa de un pick confirmado, con el lote de la fila y la referencia
     * de pick que lo originó (si la hay).
     */
    private function appendPickMovement(LocationStock $stock, int $quantity, ?string $pickRef): void
    {
        $this->stock->appendMovement(new StockMovement(
            $stock->id(),
            $stock->locationId(),
            $stock->nodeId(),
            $stock->sku(),
            -$quantity,
            'pick',
            $this->clock->now(),
            $stock->lot(),
            $stock->serial(),
            $stock->expiresAt(),
            $pickRef,
        ));
    }
}
