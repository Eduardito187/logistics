<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\ApplySlottingMove;

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Warehouse\Application\Service\BinCapacityChecker;
use Logistics\Warehouse\Domain\Contract\LocationStockRepository;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\Model\LocationStock;
use Logistics\Warehouse\Domain\ValueObject\LocationStockId;
use Logistics\Warehouse\Domain\ValueObject\StockMovement;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;

/**
 * Aplica un movimiento de re-slotting (AI-001): baja la cantidad del SKU en el bin ORIGEN y la sube en el bin
 * DESTINO, con motivo `reslotting`. Cierra el lazo del plan de auto-slotting, que hasta ahora solo sugería.
 *
 * Opera sobre la fila canónica SIN seguimiento de lote del par (ubicación, SKU) — la misma que mueve el
 * put-away simple y la que agrega el plan del slotting — vía `findByLocationAndSku` (toma el lock pesimista de
 * la fila dentro de la transacción, igual que el resto del WMS). El origen se descuenta con
 * `adjust(-quantity)`: el propio agregado garantiza que no quede negativo, así que si el origen no tiene la
 * cantidad, aborta sin mover nada. El destino se suma con `adjust(+quantity)` si ya tenía el SKU, o se ubica
 * por primera vez (`locate`) con la cantidad.
 *
 * Ambos asientos del ledger comparten una `ref` de correlación (para auditar el reslot como un solo hecho) y
 * los eventos salen por el stream existente `warehouse.location_stock`. El destino valida su capacidad
 * (W-005/W-078). No permite origen == destino.
 *
 * @implements CommandHandler<ApplySlottingMove>
 */
final readonly class ApplySlottingMoveHandler implements CommandHandler
{
    /** Motivo de los asientos del ledger de un re-slotting (distingue el origen del movimiento). */
    private const string REASON = 'reslotting';

    public function __construct(
        private LocationStockRepository $stock,
        private BinCapacityChecker $capacity,
        private RecordDomainEvents $recordEvents,
        private Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof ApplySlottingMove);

        if ($command->quantity <= 0) {
            throw WarehouseException::because("La cantidad a reubicar debe ser positiva: {$command->quantity}.");
        }

        $nodeId = trim($command->nodeId);
        $sku = trim($command->sku);
        $originId = WarehouseLocationId::fromString($command->originLocationId);
        $destinationId = WarehouseLocationId::fromString($command->destinationLocationId);

        if ($originId->equals($destinationId)) {
            throw WarehouseException::because('El origen y el destino del re-slotting no pueden ser la misma ubicación.');
        }

        $reason = $command->reason !== null ? trim($command->reason) : '';
        if ($reason === '') {
            $reason = self::REASON;
        }

        // Correlación de los dos asientos del ledger: el ref del comando o uno generado (reslot como un hecho).
        $ref = $command->ref !== null && trim($command->ref) !== '' ? trim($command->ref) : LocationStockId::generate()->toString();

        // Capacidad del destino (W-005/W-078): no sobre-llenar el bin receptor. Se valida ANTES de mover.
        $this->capacity->assertCanAdd($command->destinationLocationId, $sku, $command->quantity, $nodeId);

        // Salida en el origen: el agregado impide dejar la cantidad en negativo (valida que haya lo que se mueve).
        $origin = $this->stock->findByLocationAndSku($originId, $sku);
        if ($origin === null) {
            throw WarehouseException::because(
                "El producto {$sku} no está ubicado en la ubicación origen; no hay qué reubicar.",
            );
        }
        $origin->adjust(-$command->quantity, $reason);
        $this->stock->save($origin);
        $this->appendMovement($origin, -$command->quantity, $reason, $ref);

        // Entrada en el destino: ubica nuevo si no tenía el SKU, o suma si ya lo tenía.
        $destination = $this->stock->findByLocationAndSku($destinationId, $sku);
        if ($destination === null) {
            $destination = LocationStock::locate(
                $this->stock->nextIdentity(),
                $destinationId,
                $nodeId !== '' ? $nodeId : $origin->nodeId(),
                $sku,
                $command->quantity,
            );
        } else {
            $destination->adjust($command->quantity, $reason);
        }
        $this->stock->save($destination);
        $this->appendMovement($destination, $command->quantity, $reason, $ref);

        $this->recordEvents->record($origin->releaseEvents(), 'warehouse.location_stock');
        $this->recordEvents->record($destination->releaseEvents(), 'warehouse.location_stock');
    }

    /**
     * Asienta en el ledger un lado del re-slotting (salida o entrada) con la `ref` que correlaciona ambos.
     */
    private function appendMovement(LocationStock $stock, int $delta, string $reason, string $ref): void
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
            $ref,
        ));
    }
}
