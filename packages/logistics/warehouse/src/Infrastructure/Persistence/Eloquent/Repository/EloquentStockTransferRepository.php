<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Repository;

use Logistics\Warehouse\Domain\Contract\StockTransferRepository;
use Logistics\Warehouse\Domain\Model\StockTransfer;
use Logistics\Warehouse\Domain\ValueObject\StockTransferId;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseStockTransferRecord;

/**
 * Implementación Eloquent del repositorio de transferencias de stock (lado de escritura, W-004/W-089).
 */
final readonly class EloquentStockTransferRepository implements StockTransferRepository
{
    public function nextIdentity(): StockTransferId
    {
        return StockTransferId::generate();
    }

    public function save(StockTransfer $transfer): void
    {
        WarehouseStockTransferRecord::query()->updateOrCreate(['id' => $transfer->id()->toString()], [
            'id' => $transfer->id()->toString(),
            'transfer_ref' => $transfer->transferRef(),
            'origin_location_id' => $transfer->originLocationId()->toString(),
            'origin_node_id' => $transfer->originNodeId(),
            'destination_location_id' => $transfer->destinationLocationId()->toString(),
            'destination_node_id' => $transfer->destinationNodeId(),
            'sku' => $transfer->sku(),
            'lot' => $transfer->lot(),
            'serial' => $transfer->serial(),
            'qty' => $transfer->quantity(),
            'actor_id' => $transfer->actorId(),
            'actor_type' => $transfer->actorType(),
            'occurred_at' => $transfer->occurredAt()->format('Y-m-d H:i:sP'),
        ]);
    }

    public function existsByRef(string $transferRef): bool
    {
        $query = WarehouseStockTransferRecord::query()->where('transfer_ref', trim($transferRef));

        // Dentro de la transacción del comando, bloquea la posible fila para serializar reintentos concurrentes
        // del MISMO transfer_ref (uno inserta; el otro ve la fila y corta como no-op idempotente).
        if ($query->getQuery()->getConnection()->transactionLevel() > 0) {
            $query->lockForUpdate();
        }

        return $query->exists();
    }
}
