<?php

declare(strict_types=1);

namespace Logistics\Execution\Infrastructure\ReadModel;

use Logistics\Execution\Application\Contract\LocationInventoryWriter;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Warehouse\Application\Command\AdjustLocationInventory\AdjustLocationInventory;
use Throwable;

/**
 * Descuenta el inventario de una ubicación del WMS (warehouse) despachando su comando público
 * AdjustLocationInventory por el CommandBus compartido: sin dependencia composer entre contextos.
 *
 * Tolerante: si el WMS no está disponible, se reporta y se sigue, para no trabar el picking en terreno por el
 * inventario (el asiento se puede reconciliar después).
 */
final readonly class CommandBusLocationInventoryWriter implements LocationInventoryWriter
{
    public function __construct(
        private CommandBus $commandBus,
    ) {}

    public function adjust(string $locationId, string $sku, int $delta, string $reason): void
    {
        try {
            $this->commandBus->dispatch(new AdjustLocationInventory($locationId, $sku, $delta, $reason));
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
