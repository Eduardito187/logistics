<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\ReservePick;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Warehouse\Domain\Contract\LocationStockRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

/**
 * Reserva cantidad de un SKU en una ubicación para un pick, persiste el saldo y publica el evento al
 * outbox. No asienta movimiento en el ledger: reservar no cambia la cantidad vigente (la mercadería sigue
 * en el estante), solo la compromete. El producto debe estar ubicado ahí.
 *
 * @implements CommandHandler<ReservePick>
 */
final readonly class ReservePickHandler implements CommandHandler
{
    public function __construct(
        private LocationStockRepository $stock,
        private RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof ReservePick);

        $locationId = WarehouseLocationId::fromString($command->locationId);
        $stock = $this->stock->findByLocationAndSku($locationId, trim($command->sku));
        if ($stock === null) {
            throw WarehouseException::because("El producto {$command->sku} no está ubicado en esa ubicación; ubicalo primero.");
        }

        $stock->reserve($command->quantity);

        $this->stock->save($stock);
        $this->recordEvents->record($stock->releaseEvents(), 'warehouse.location_stock');
    }
}
