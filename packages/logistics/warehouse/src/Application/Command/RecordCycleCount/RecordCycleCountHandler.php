<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\RecordCycleCount;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Warehouse\Domain\Contract\CycleCountRepository;
use Logistics\Warehouse\Domain\Contract\LocationStockRepository;
use Logistics\Warehouse\Domain\Contract\WarehouseLocationRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\CycleCount;
use Logistics\Warehouse\Domain\Model\LocationStock;
use Logistics\Warehouse\Domain\ValueObject\StockMovement;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

/**
 * Registra un conteo cíclico (F10.2): compara la cantidad contada con la del sistema y, si difieren, aplica
 * el ajuste por la MISMA mecánica del inventario (adjust si el SKU ya está ubicado, locate si no), con motivo
 * `cycle count` y su asiento en el ledger. El conteo SIEMPRE se registra como historial de auditoría, aunque
 * el delta sea 0. Cada hecho se publica al outbox.
 *
 * @implements CommandHandler<RecordCycleCount>
 */
final readonly class RecordCycleCountHandler implements CommandHandler
{
    /** Motivo del asiento del ledger para una reconciliación por conteo cíclico. */
    private const string REASON = 'cycle count';

    public function __construct(
        private WarehouseLocationRepository $locations,
        private LocationStockRepository $stock,
        private CycleCountRepository $cycleCounts,
        private RecordDomainEvents $recordEvents,
        private Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof RecordCycleCount);

        if ($command->countedQuantity < 0) {
            throw WarehouseException::because("La cantidad contada no puede ser negativa: {$command->countedQuantity}.");
        }

        $locationId = WarehouseLocationId::fromString($command->locationId);
        $location = $this->locations->findById($locationId);
        if ($location === null) {
            throw WarehouseException::because("No existe la ubicación {$command->locationId}.");
        }

        $sku = trim($command->sku);
        if ($sku === '') {
            throw WarehouseException::because('El conteo cíclico requiere un SKU.');
        }

        $nodeId = $location->nodeId();
        $stock = $this->stock->findByLocationAndSku($locationId, $sku);
        $systemQuantity = $stock?->quantity() ?? 0;
        $delta = $command->countedQuantity - $systemQuantity;

        if ($delta !== 0) {
            if ($stock !== null) {
                $stock->adjust($delta, self::REASON);
            } else {
                // El SKU no estaba ubicado (sistema = 0): el conteo lo da de alta con la cantidad contada.
                $stock = LocationStock::locate(
                    $this->stock->nextIdentity(),
                    $locationId,
                    $nodeId,
                    $sku,
                    $command->countedQuantity,
                );
            }

            $this->stock->save($stock);
            $this->stock->appendMovement(new StockMovement(
                $stock->id(),
                $locationId,
                $nodeId,
                $sku,
                $delta,
                self::REASON,
                $this->clock->now(),
            ));

            $this->recordEvents->record($stock->releaseEvents(), 'warehouse.location_stock');
        }

        // Historial: el conteo se registra SIEMPRE, aun sin diferencia (traza de la lectura física).
        $cycleCount = CycleCount::record(
            $this->cycleCounts->nextIdentity(),
            $nodeId,
            $locationId,
            $sku,
            $systemQuantity,
            $command->countedQuantity,
            $command->countedBy,
            $this->clock->now(),
        );
        $this->cycleCounts->save($cycleCount);
        $this->recordEvents->record($cycleCount->releaseEvents(), 'warehouse.cycle_count');
    }
}
