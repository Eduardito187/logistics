<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\AdjustLocationInventory;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Warehouse\Application\Service\BinCapacityChecker;
use Logistics\Warehouse\Domain\Contract\LocationStockRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\ValueObject\StockMovement;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

/**
 * Ajusta la cantidad de un SKU en una ubicación, persiste el saldo, registra el asiento del ledger y
 * publica los eventos al outbox. El producto debe estar ya ubicado ahí (LocateProduct primero).
 *
 * @implements CommandHandler<AdjustLocationInventory>
 */
final readonly class AdjustLocationInventoryHandler implements CommandHandler
{
    public function __construct(
        private LocationStockRepository $stock,
        private BinCapacityChecker $capacity,
        private RecordDomainEvents $recordEvents,
        private Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof AdjustLocationInventory);

        $locationId = WarehouseLocationId::fromString($command->locationId);
        $sku = trim($command->sku);

        $stock = $this->stock->findByLocationAndSku($locationId, $sku);
        if ($stock === null) {
            throw WarehouseException::because("El producto {$sku} no está ubicado en esa ubicación; ubicalo primero.");
        }

        // Invariante de capacidad del bin (W-005/W-078): sólo un ajuste POSITIVO (ingreso) puede sobre-llenar.
        if ($command->delta > 0) {
            $this->capacity->assertCanAdd($command->locationId, $sku, $command->delta, $stock->nodeId());
        }

        $stock->adjust($command->delta, $command->reason);

        $this->stock->save($stock);
        $this->stock->appendMovement(new StockMovement(
            $stock->id(),
            $locationId,
            $stock->nodeId(),
            $stock->sku(),
            $command->delta,
            trim($command->reason),
            $this->clock->now(),
        ));

        $this->recordEvents->record($stock->releaseEvents(), 'warehouse.location_stock');
    }
}
