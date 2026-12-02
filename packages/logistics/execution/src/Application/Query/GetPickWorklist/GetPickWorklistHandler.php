<?php

declare(strict_types=1);

namespace Logistics\Execution\Application\Query\GetPickWorklist;

use Logistics\Execution\Application\ReadModel\PickWorklistView;
use Logistics\Execution\Domain\Contract\DeliveryRepository;
use Logistics\Execution\Domain\Contract\PickTaskRepository;
use Logistics\Execution\Domain\Exception\ExecutionException;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Devuelve la lista de picking de un envío con su saldo. Cruza con el agregado Delivery (mismo contexto) para
 * marcar los bultos ya entregados: así la vista muestra el saldo «entregado vs pendiente» por bulto a escala
 * (4.3). Null si la lista todavía no se armó.
 *
 * @implements QueryHandler<GetPickWorklist, ?PickWorklistView>
 */
final class GetPickWorklistHandler implements QueryHandler
{
    public function __construct(
        private readonly PickTaskRepository $tasks,
        private readonly DeliveryRepository $deliveries,
    ) {}

    public function handle(Query $query): ?PickWorklistView
    {
        if (!$query instanceof GetPickWorklist) {
            throw ExecutionException::because('GetPickWorklistHandler solo maneja GetPickWorklist');
        }

        $task = $this->tasks->findByShipmentId($query->shipmentId);
        if ($task === null) {
            return null;
        }

        $delivery = $this->deliveries->findByShipmentId($query->shipmentId);
        $deliveredUnitIds = $delivery?->deliveredUnitIds() ?? [];

        return PickWorklistView::fromTask($task, $deliveredUnitIds);
    }
}
