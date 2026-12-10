<?php

declare(strict_types=1);

namespace Logistics\Execution\Presentation\Http;

use App\Http\Support\ApiPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Network\Application\Query\ListCarrierHandoffHubs\ListCarrierHandoffHubs;
use Logistics\Network\Application\ReadModel\CarrierHandoffHubView;

/**
 * GET /app/deliveries/{shipmentId}/carrier-hubs — HUBS DE TRANSFERENCIA válidos para el handoff a la
 * transportadora de un envío (puerta app).
 *
 * La app Flutter la consume para mostrar un SELECT de almacenes de handoff en vez de que el chofer tipee o
 * escanee a mano el `carrier_hub_node_id` que recibe `POST /app/deliveries/{shipmentId}/carrier-handoff`.
 * Mismo alcance por envío que el resto de deliveries (middleware `order.scope`). Lectura por CQRS: delega en
 * el contexto network (dueño de los nodos) vía el QueryBus.
 *
 * 404 `shipment_not_found` si el envío no existe; si existe, devuelve la lista (posiblemente vacía) de hubs.
 * Paginación OPT-IN: sin parámetros de paginación, devuelve `{ data: [...] }` como el resto de listados.
 */
final class ListCarrierHandoffHubsController extends ExecutionController
{
    public function __invoke(Request $request, string $shipmentId): JsonResponse
    {
        /** @var list<CarrierHandoffHubView>|null $hubs */
        $hubs = $this->queryBus->ask(new ListCarrierHandoffHubs($shipmentId));

        if ($hubs === null) {
            return $this->problem('shipment_not_found', 'Shipment not found.', 404);
        }

        $items = array_map(static fn (CarrierHandoffHubView $hub): array => $hub->toArray(), $hubs);

        if (ApiPagination::requested($request)) {
            return new JsonResponse(ApiPagination::paginate($items, $request));
        }

        return new JsonResponse(['data' => $items]);
    }
}
