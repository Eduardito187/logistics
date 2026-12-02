<?php

declare(strict_types=1);

namespace Logistics\Execution\Application\Command\AssemblePickTask;

use DateTimeImmutable;
use Logistics\Execution\Application\Contract\ShipmentUnitIdsReader;
use Logistics\Execution\Application\Contract\ShipmentUnitProductReader;
use Logistics\Execution\Application\Contract\WarehouseLocationReader;
use Logistics\Execution\Domain\Contract\PickTaskRepository;
use Logistics\Execution\Domain\Exception\ExecutionException;
use Logistics\Execution\Domain\Model\PickTask;
use Logistics\Execution\Domain\ValueObject\PickLine;
use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandHandler;

/**
 * Arma la lista de picking (worklist 3.2): un renglón por bulto del envío, con su producto (nombre + SKU) y
 * la ubicación del WMS de dónde recogerlo. Graba PickTaskAssembled.
 *
 * Idempotente por envío: si ya existe una lista, no rearma ni re-emite. Tolerante al WMS: un SKU sin
 * ubicación deja el renglón sin ubicación (el picking sigue siendo posible).
 *
 * @implements CommandHandler<AssemblePickTask>
 */
final class AssemblePickTaskHandler implements CommandHandler
{
    public function __construct(
        private readonly PickTaskRepository $tasks,
        private readonly ShipmentUnitIdsReader $unitIds,
        private readonly ShipmentUnitProductReader $products,
        private readonly WarehouseLocationReader $locations,
        private readonly RecordDomainEvents $recordEvents,
    ) {}

    public function handle(Command $command): void
    {
        if (!$command instanceof AssemblePickTask) {
            throw ExecutionException::because('AssemblePickTaskHandler solo maneja AssemblePickTask');
        }

        if ($this->tasks->findByShipmentId($command->shipmentId) !== null) {
            return;
        }

        $unitIds = $this->unitIds->forShipmentIds([$command->shipmentId])[$command->shipmentId] ?? [];
        if ($unitIds === []) {
            throw ExecutionException::because('el envío no tiene bultos para armar la lista de picking');
        }

        $products = $this->products->forUnitIds($unitIds);
        $node = $command->nodeId !== null && trim($command->nodeId) !== '' ? trim($command->nodeId) : null;

        // Ubicaciones por SKU: se consultan una vez por SKU (no por bulto) para no repetir la lectura del WMS
        // cuando varios bultos comparten producto.
        $locationBySku = [];
        $lines = [];
        foreach ($unitIds as $unitId) {
            $product = $products[$unitId] ?? null;
            $sku = $product['sku'] ?? null;
            $productName = $product['product_name'] ?? null;

            $location = null;
            if ($sku !== null && $sku !== '') {
                $locationBySku[$sku] ??= $this->locations->locationsForSku($sku, $node)[0] ?? null;
                $location = $locationBySku[$sku];
            }

            $lines[] = PickLine::of(
                $unitId,
                $sku,
                $productName,
                $location['location_id'] ?? null,
                $location['code'] ?? null,
                1,
            );
        }

        $task = PickTask::assemble(
            $this->tasks->nextIdentity(),
            $command->shipmentId,
            $node ?? '',
            $lines,
            new DateTimeImmutable($command->occurredAt),
        );

        $this->tasks->save($task);
        $this->recordEvents->record($task->releaseEvents(), 'execution.pick_task');
    }
}
