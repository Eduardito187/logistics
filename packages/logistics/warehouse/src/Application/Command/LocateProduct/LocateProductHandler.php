<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\LocateProduct;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Warehouse\Application\Service\BinCapacityChecker;
use Logistics\Warehouse\Domain\Contract\LocationStockRepository;
use Logistics\Warehouse\Domain\Contract\WarehouseLocationRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\LocationStock;
use Logistics\Warehouse\Domain\ValueObject\StockMovement;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

/**
 * Asigna un producto a una ubicación: da de alta su inventario con la cantidad inicial, registra el
 * primer asiento del ledger (si la cantidad es > 0) y publica los eventos al outbox. La ubicación debe
 * existir y estar activa; un SKU no puede ubicarse dos veces en la misma ubicación (luego se ajusta).
 *
 * @implements CommandHandler<LocateProduct>
 */
final readonly class LocateProductHandler implements CommandHandler
{
    public function __construct(
        private WarehouseLocationRepository $locations,
        private LocationStockRepository $stock,
        private BinCapacityChecker $capacity,
        private RecordDomainEvents $recordEvents,
        private Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof LocateProduct);

        $locationId = WarehouseLocationId::fromString($command->locationId);
        $location = $this->locations->findById($locationId);
        if ($location === null) {
            throw WarehouseException::because("No existe la ubicación {$command->locationId}.");
        }
        if (!$location->isActive()) {
            throw WarehouseException::because("La ubicación {$location->code()} está inactiva: no se puede ubicar producto ahí.");
        }

        $sku = trim($command->sku);
        if ($this->stock->findByLocationAndSku($locationId, $sku) !== null) {
            throw WarehouseException::because("El producto {$sku} ya está ubicado en {$location->code()}; ajustá su cantidad.");
        }

        // Invariante de capacidad del bin (W-005/W-078): ubicar con cantidad inicial no puede sobre-llenarlo.
        $this->capacity->assertCanAdd($command->locationId, $sku, $command->quantity, $location->nodeId());

        $stock = LocationStock::locate(
            $this->stock->nextIdentity(),
            $locationId,
            $location->nodeId(),
            $sku,
            $command->quantity,
        );

        $this->stock->save($stock);
        if ($command->quantity > 0) {
            $this->stock->appendMovement(new StockMovement(
                $stock->id(),
                $locationId,
                $location->nodeId(),
                $stock->sku(),
                $command->quantity,
                'initial placement',
                $this->clock->now(),
            ));
        }

        $this->recordEvents->record($stock->releaseEvents(), 'warehouse.location_stock');
    }
}
