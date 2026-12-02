<?php

declare(strict_types=1);

namespace Logistics\Execution\Application\Command\AssemblePickTask;

use Logistics\Shared\Application\Command\Command;

/**
 * Arma la lista de picking de un envío: resuelve sus bultos, el producto de cada uno y la ubicación del WMS
 * de dónde recogerlo. Idempotente por envío: si ya hay una lista, no la rearma.
 *
 * `nodeId` acota la búsqueda de ubicaciones al almacén del preparador (null = cualquier nodo con stock).
 */
final readonly class AssemblePickTask implements Command
{
    public function __construct(
        public string $shipmentId,
        public ?string $nodeId,
        public string $occurredAt,
    ) {}
}
