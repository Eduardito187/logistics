<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\ConfirmPick;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Warehouse\Domain\Contract\LocationStockRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\ValueObject\StockMovement;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

/**
 * Confirma un pick: la cantidad reservada deja físicamente la ubicación. Baja la reserva y la cantidad
 * vigente, asienta el movimiento NEGATIVO en el ledger con motivo 'pick' (la salida real del estante) y
 * publica el evento al outbox. El producto debe estar ubicado ahí y tener reserva suficiente.
 *
 * @implements CommandHandler<ConfirmPick>
 */
final readonly class ConfirmPickHandler implements CommandHandler
{
    public function __construct(
        private LocationStockRepository $stock,
        private RecordDomainEvents $recordEvents,
        private Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof ConfirmPick);

        $locationId = WarehouseLocationId::fromString($command->locationId);
        $stock = $this->stock->findByLocationAndSku($locationId, trim($command->sku));
        if ($stock === null) {
            throw WarehouseException::because("El producto {$command->sku} no está ubicado en esa ubicación; ubicalo primero.");
        }

        $stock->confirmPick($command->quantity);

        $this->stock->save($stock);
        $this->stock->appendMovement(new StockMovement(
            $stock->id(),
            $locationId,
            $stock->nodeId(),
            $stock->sku(),
            -$command->quantity,
            'pick',
            $this->clock->now(),
        ));

        $this->recordEvents->record($stock->releaseEvents(), 'warehouse.location_stock');
    }
}
