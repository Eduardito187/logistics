<?php

declare(strict_types=1);

namespace Logistics\Execution\Domain\Contract;

use Logistics\Execution\Domain\Model\PickTask;
use Logistics\Execution\Domain\ValueObject\PickTaskId;

/**
 * Repositorio del agregado PickTask. Una lista de picking por envío (clave natural: shipment_id).
 */
interface PickTaskRepository
{
    public function nextIdentity(): PickTaskId;

    public function save(PickTask $task): void;

    public function findByShipmentId(string $shipmentId): ?PickTask;
}
