<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\TransferStock;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Warehouse\Application\Service\BinCapacityChecker;
use Logistics\Warehouse\Domain\Contract\LocationStockRepository;
use Logistics\Warehouse\Domain\Contract\StockTransferRepository;
use Logistics\Warehouse\Domain\Contract\WarehouseLocationRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\LocationStock;
use Logistics\Warehouse\Domain\Model\StockTransfer;
use Logistics\Warehouse\Domain\ValueObject\StockMovement;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

/**
 * Transfiere stock de una ubicación a otra (W-004/W-089), inter-bin o inter-nodo, en UNA transacción (la abre
 * el TransactionalCommandBus): baja el disponible en el origen, lo sube en el destino, asienta DOS movimientos
 * en el ledger (salida -qty `transfer_out`, entrada +qty `transfer_in`) correlacionados por `transfer_ref`, y
 * graba el hecho `StockTransferred`. Idempotente por `transfer_ref`.
 *
 * Reglas: el origen debe tener disponible suficiente (nunca mueve stock reservado); el destino debe existir y
 * estar activo; el destino respeta la invariante de capacidad del bin (W-005/W-078). Si el destino no tenía el
 * SKU/lote, se ubica nuevo (heredando el vencimiento del lote del origen); si lo tenía, se suma.
 *
 * @implements CommandHandler<TransferStock>
 */
final readonly class TransferStockHandler implements CommandHandler
{
    public function __construct(
        private LocationStockRepository $stock,
        private WarehouseLocationRepository $locations,
        private StockTransferRepository $transfers,
        private BinCapacityChecker $capacity,
        private RecordDomainEvents $recordEvents,
        private Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof TransferStock);

        // Idempotencia: un reintento del mismo traspaso no mueve stock otra vez.
        if ($this->transfers->existsByRef($command->transferRef)) {
            return;
        }

        $sku = trim($command->sku);
        $originId = WarehouseLocationId::fromString($command->originLocationId);
        $destinationId = WarehouseLocationId::fromString($command->destinationLocationId);

        if ($originId->equals($destinationId)) {
            throw WarehouseException::because('El origen y el destino de la transferencia no pueden ser la misma ubicación.');
        }

        $destination = $this->locations->findById($destinationId);
        if ($destination === null) {
            throw WarehouseException::because("No existe la ubicación destino {$command->destinationLocationId}.");
        }
        if (!$destination->isActive()) {
            throw WarehouseException::because("La ubicación destino {$destination->code()} está inactiva: no se puede transferir ahí.");
        }

        // Capacidad del destino (W-005/W-078): no sobre-llenar el bin receptor.
        $this->capacity->assertCanAdd($command->destinationLocationId, $sku, $command->quantity, $destination->nodeId());

        // Salida en el origen (exige disponible suficiente; nunca mueve stock reservado).
        $origin = $this->stock->findByLocationSkuLotSerial($originId, $sku, $command->lot, $command->serial);
        if ($origin === null) {
            throw WarehouseException::because("El producto {$command->sku} no está ubicado en la ubicación origen; no hay qué transferir.");
        }
        $origin->transferOut($command->quantity);
        $this->stock->save($origin);
        $this->appendMovement($origin, -$command->quantity, 'transfer_out', $command->transferRef);

        // Entrada en el destino (ubica nuevo si no existía la combinación SKU/lote/serie).
        $destinationStock = $this->stock->findByLocationSkuLotSerial($destinationId, $sku, $command->lot, $command->serial);
        if ($destinationStock === null) {
            $destinationStock = LocationStock::locate(
                $this->stock->nextIdentity(),
                $destinationId,
                $destination->nodeId(),
                $sku,
                $command->quantity,
                $origin->lot(),
                $origin->serial(),
                $origin->expiresAt(),
            );
        } else {
            $destinationStock->transferIn($command->quantity);
        }
        $this->stock->save($destinationStock);
        $this->appendMovement($destinationStock, $command->quantity, 'transfer_in', $command->transferRef);

        $this->recordEvents->record($origin->releaseEvents(), 'warehouse.location_stock');
        $this->recordEvents->record($destinationStock->releaseEvents(), 'warehouse.location_stock');

        // Cabecera auditable del traspaso (clave de idempotencia) + hecho de dominio.
        $transfer = StockTransfer::record(
            $this->transfers->nextIdentity(),
            $command->transferRef,
            $originId,
            $origin->nodeId(),
            $destinationId,
            $destination->nodeId(),
            $sku,
            $origin->lot(),
            $origin->serial(),
            $command->quantity,
            $command->actorId,
            $command->actorType,
            $this->clock->now(),
        );
        $this->transfers->save($transfer);
        $this->recordEvents->record($transfer->releaseEvents(), 'warehouse.stock_transfer');
    }

    /**
     * Asienta en el ledger un lado de la transferencia (salida o entrada), con el lote de la fila y el
     * `transfer_ref` que correlaciona ambos asientos.
     */
    private function appendMovement(LocationStock $stock, int $delta, string $reason, string $transferRef): void
    {
        $this->stock->appendMovement(new StockMovement(
            $stock->id(),
            $stock->locationId(),
            $stock->nodeId(),
            $stock->sku(),
            $delta,
            $reason,
            $this->clock->now(),
            $stock->lot(),
            $stock->serial(),
            $stock->expiresAt(),
            $transferRef,
        ));
    }
}
