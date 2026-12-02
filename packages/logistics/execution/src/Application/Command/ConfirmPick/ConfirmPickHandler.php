<?php

declare(strict_types=1);

namespace Logistics\Execution\Application\Command\ConfirmPick;

use DateTimeImmutable;
use Logistics\Execution\Application\Contract\LocationInventoryWriter;
use Logistics\Execution\Application\Contract\ProductBarcodeResolver;
use Logistics\Execution\Domain\Contract\PickTaskRepository;
use Logistics\Execution\Domain\Exception\ExecutionException;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Confirma el pick de un bulto (3.2): valida por etiqueta de bulto o por código de barras del producto,
 * marca el bulto recogido, descuenta el inventario de su ubicación en el WMS (motivo 'pick') y cierra la
 * lista al completar. Graba UnitPicked (y PickTaskClosed al cerrar).
 *
 * Reúsa el estado por bulto: re-confirmar un bulto ya recogido es un no-op idempotente que NO vuelve a
 * descontar inventario. El saldo pendiente queda en la lista para una próxima pasada.
 *
 * @implements CommandHandler<ConfirmPick>
 */
final class ConfirmPickHandler implements CommandHandler
{
    /** Motivo del asiento de inventario del WMS al recoger un bulto. */
    private const string PICK_REASON = 'pick';

    public function __construct(
        private readonly PickTaskRepository $tasks,
        private readonly ProductBarcodeResolver $barcodes,
        private readonly LocationInventoryWriter $inventory,
        private readonly RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        if (!$command instanceof ConfirmPick) {
            throw ExecutionException::because('ConfirmPickHandler solo maneja ConfirmPick');
        }

        $task = $this->tasks->findByShipmentId($command->shipmentId);
        if ($task === null) {
            throw ExecutionException::because('no hay una lista de picking armada para este envío');
        }

        $unitId = $this->resolveUnit($command, $task->firstPendingUnitForSku(...));

        $line = $task->lineFor($unitId);
        if ($line === null) {
            throw ExecutionException::because("el bulto {$unitId} no pertenece a esta lista de picking");
        }

        $changed = $task->confirmPick($unitId, new DateTimeImmutable($command->occurredAt));

        $this->tasks->save($task);
        $this->recordEvents->record($task->releaseEvents(), 'execution.pick_task');

        // Descuento de inventario una sola vez (solo si este escaneo recogió el bulto y hay ubicación + SKU).
        if ($changed && $line->locationId !== null && $line->sku !== null) {
            $this->inventory->adjust($line->locationId, $line->sku, -$line->quantity, self::PICK_REASON);
        }
    }

    /**
     * Resuelve el bulto a recoger: por etiqueta (`unitId`) o por código de barras del producto (`barcode` →
     * SKU → primer bulto pendiente de ese SKU).
     *
     * @param callable(string): ?string $pendingForSku
     */
    private function resolveUnit(ConfirmPick $command, callable $pendingForSku): string
    {
        $unitId = $command->unitId !== null ? trim($command->unitId) : '';
        if ($unitId !== '') {
            return $unitId;
        }

        $barcode = $command->barcode !== null ? trim($command->barcode) : '';
        if ($barcode === '') {
            throw ExecutionException::because('el pick requiere la etiqueta del bulto (unit_id) o el código de barras del producto (barcode)');
        }

        $sku = $this->barcodes->resolve($barcode);
        if ($sku === null || trim($sku) === '') {
            throw ExecutionException::because("el código de barras {$barcode} no corresponde a ningún producto conocido");
        }

        $pending = $pendingForSku(trim($sku));
        if ($pending === null) {
            throw ExecutionException::because("no queda ningún bulto pendiente del producto {$sku} en esta lista de picking");
        }

        return $pending;
    }
}
