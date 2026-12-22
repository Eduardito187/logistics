<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\ApproveSlottingMoves;

use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Command\CommandHandler;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Warehouse\Application\Command\ApplySlottingMove\ApplySlottingMove;
use Logistics\Warehouse\Domain\Contract\LocationStockRepository;
use Logistics\Warehouse\Domain\Contract\SlottingApplicationLedger;
use Logistics\Warehouse\Domain\ValueObject\SlottingApplication;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLocationId;
use Throwable;

/**
 * Handler del lote de aprobación de auto-slotting (B2). Por cada movimiento marcado:
 *
 *   1. valida que origen y destino difieran;
 *   2. resuelve la cantidad a mover desde el saldo DISPONIBLE vivo del SKU en el bin de origen (fuente
 *      autoritativa, nunca el cliente); si no hay disponible, lo omite;
 *   3. RESERVA la clave estable en el ledger ANTES de mover (idempotencia: si ya estaba aplicada, lo omite);
 *   4. despacha un {@see ApplySlottingMove} por el CommandBus (reusa el flujo de movimiento real, cada uno en
 *      su propia transacción), con el `moveKey` como `ref` para correlacionar los asientos del ledger;
 *   5. si el put-away falla, LIBERA la reserva (modo de falla seguro: no mover) y lo cuenta como omitido.
 *
 * Mide el ahorro (metros al frente de picking) de lo efectivamente aplicado. Expone contadores de la última
 * corrida para que la página y el comando de consola los muestren. No se registra en el bus CQRS: se invoca
 * directo para no anidar transacciones y poder leer sus contadores.
 *
 * @implements CommandHandler<ApproveSlottingMoves>
 */
final class ApproveSlottingMovesHandler implements CommandHandler
{
    private int $lastApplied = 0;

    private int $lastSkipped = 0;

    private int $lastUnitsMoved = 0;

    private float $lastMetersSaved = 0.0;

    public function __construct(
        private readonly LocationStockRepository $stock,
        private readonly SlottingApplicationLedger $ledger,
        private readonly CommandBus $commandBus,
        private readonly Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        assert($command instanceof ApproveSlottingMoves);

        $this->lastApplied = 0;
        $this->lastSkipped = 0;
        $this->lastUnitsMoved = 0;
        $this->lastMetersSaved = 0.0;

        $nodeId = trim($command->nodeId);
        $source = $command->source === ApproveSlottingMoves::SOURCE_AUTO
            ? ApproveSlottingMoves::SOURCE_AUTO
            : ApproveSlottingMoves::SOURCE_MANUAL;

        foreach ($command->moves as $approval) {
            $this->applyOne($nodeId, $approval, $source);
        }
    }

    /**
     * Aplica un movimiento del lote (o lo omite). Tolerante a fallos: nunca propaga para no cortar el lote.
     */
    private function applyOne(string $nodeId, SlottingMoveApproval $approval, string $source): void
    {
        $sku = trim($approval->sku);
        $originRaw = trim($approval->originLocationId);
        $destinationRaw = trim($approval->destinationLocationId);

        if ($sku === '' || $originRaw === '' || $destinationRaw === '' || $originRaw === $destinationRaw) {
            $this->lastSkipped++;

            return;
        }

        // Cantidad autoritativa: saldo DISPONIBLE vivo del SKU en la fila canónica (sin lote) del bin de origen.
        // Mueve solo lo no reservado para no pisar picks en curso. Sin disponible, no hay qué reslotear.
        $quantity = $this->availableInOrigin($originRaw, $sku);
        if ($quantity < 1) {
            $this->lastSkipped++;

            return;
        }

        $application = new SlottingApplication(
            moveKey: $approval->moveKey,
            nodeId: $nodeId,
            sku: $sku,
            originLocationId: $originRaw,
            destinationLocationId: $destinationRaw,
            quantity: $quantity,
            distanceBeforeM: $approval->distanceBeforeM,
            distanceAfterM: $approval->distanceAfterM,
            gainM: $approval->gainM,
            confidence: $approval->confidence,
            source: $source,
            ref: $approval->moveKey,
            appliedAt: $this->clock->now(),
        );

        // Reserva ANTES de mover: si la clave ya estaba aplicada, no se reaplica (idempotencia del lazo).
        if (!$this->ledger->claim($application)) {
            $this->lastSkipped++;

            return;
        }

        try {
            $this->commandBus->dispatch(new ApplySlottingMove(
                nodeId: $nodeId,
                sku: $sku,
                originLocationId: $originRaw,
                destinationLocationId: $destinationRaw,
                quantity: $quantity,
                reason: 'reslotting',
                ref: $approval->moveKey,
            ));
        } catch (Throwable) {
            // El put-away falló (capacidad del destino, carrera, etc.): libera la reserva para poder reintentar
            // y cuéntalo como omitido. No corta el resto del lote.
            $this->ledger->release($approval->moveKey);
            $this->lastSkipped++;

            return;
        }

        $this->lastApplied++;
        $this->lastUnitsMoved += $quantity;
        $this->lastMetersSaved = round($this->lastMetersSaved + max(0.0, $approval->gainM), 2);
    }

    /**
     * Saldo DISPONIBLE (on-hand menos reservado) del SKU en la fila sin seguimiento de lote del bin de origen.
     * 0 si el producto no está ubicado ahí o si el repositorio no puede leerlo.
     */
    private function availableInOrigin(string $originLocationId, string $sku): int
    {
        try {
            $origin = $this->stock->findByLocationAndSku(WarehouseLocationId::fromString($originLocationId), $sku);
        } catch (Throwable) {
            // Id de ubicación mal formado o lectura inviable: trátalo como "sin disponible" y omite el movimiento.
            return 0;
        }

        return $origin !== null ? max(0, $origin->available()) : 0;
    }

    /**
     * Movimientos efectivamente aplicados en la última corrida.
     */
    public function lastApplied(): int
    {
        return $this->lastApplied;
    }

    /**
     * Movimientos omitidos en la última corrida (ya aplicados, sin disponible, inválidos o put-away fallido).
     */
    public function lastSkipped(): int
    {
        return $this->lastSkipped;
    }

    /**
     * Unidades reubicadas en la última corrida.
     */
    public function lastUnitsMoved(): int
    {
        return $this->lastUnitsMoved;
    }

    /**
     * Metros ahorrados al frente de picking en la última corrida (suma de las ganancias aplicadas).
     */
    public function lastMetersSaved(): float
    {
        return $this->lastMetersSaved;
    }
}
