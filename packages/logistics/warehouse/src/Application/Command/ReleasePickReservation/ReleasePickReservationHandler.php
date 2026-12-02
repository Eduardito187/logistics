<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\ReleasePickReservation;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Warehouse\Domain\Contract\LocationStockRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

/**
 * Libera una reserva de pick sin confirmar, persiste el saldo y publica el evento al outbox. No asienta
 * movimiento en el ledger: la mercadería nunca dejó el estante, solo se descompromete.
 *
 * @implements CommandHandler<ReleasePickReservation>
 */
final readonly class ReleasePickReservationHandler implements CommandHandler
{
    public function __construct(
        private LocationStockRepository $stock,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof ReleasePickReservation);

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
