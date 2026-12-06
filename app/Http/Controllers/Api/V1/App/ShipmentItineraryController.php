<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\App;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shipments\Application\Query\CheckShipmentScope\CheckShipmentScope;
use Logistics\Shipments\Application\Query\FindShipment\FindShipment;
use Logistics\Shipments\Application\Query\GetShipmentItinerary\GetShipmentItinerary;
use Logistics\Shipments\Application\ReadModel\ShipmentItineraryView;
use Logistics\Shipments\Application\ReadModel\ShipmentScopeDecision;
use Logistics\Shipments\Application\ReadModel\ShipmentView;
use Logistics\Shipments\Presentation\Http\Support\ScopeActorResolver;

/**
 * Puerta app (OLA VII — los 6 puntos de control): itinerario multi-tramo de un envío. Lista cada tramo del
 * recorrido en orden, con su PUNTO DE CONTROL legible (no empezado / en tránsito / llegó-handoff / entregado
 * al cliente), nombres resueltos de nodo y transportadora (NUNCA UUID) y los timestamps de salida/llegada.
 *
 * Es un sub-recurso de la ficha de OPERACIÓN del envío: mismo alcance por rol que GET /app/shipments/{id}
 * (404 si no existe; 403 con su `code` si está fuera del alcance del usuario). Solo lectura, vía QueryBus.
 */
final class ShipmentItineraryController extends Controller
{
    public function __construct(
        private readonly QueryBus $queryBus,
    ) {}

    public function __invoke(Request $request, string $shipment): JsonResponse
    {
        /** @var ShipmentView|null $view */
        $view = $this->queryBus->ask(new FindShipment($shipment));
        if ($view === null) {
            return $this->problem("Shipment {$shipment} not found", 404, 'not_found');
        }

        /** @var ShipmentScopeDecision $decision */
        $decision = $this->queryBus->ask(new CheckShipmentScope(ScopeActorResolver::fromUser($request->user()), shipmentIds: [$view->id]));
        if (!$decision->allowed) {
            return $this->problem((string) $decision->message, 403, (string) ($decision->code ?? 'forbidden'));
        }

        /** @var ShipmentItineraryView $itinerary */
        $itinerary = $this->queryBus->ask(new GetShipmentItinerary($view->id));

        $legs = $itinerary->toArray()['legs'];

        return new JsonResponse([
            'data' => $legs,
            'meta' => [
                'count' => count($legs),
                'shipment_id' => $itinerary->shipmentId,
            ],
        ]);
    }

    /**
     * Error RFC 7807: el motivo SIEMPRE en `detail` y en `error.message` (decisión del dueño), con `code`
     * estable. Igual que el renderer global de problemas.
     */
    private function problem(string $message, int $status, string $code): JsonResponse
    {
        return new JsonResponse([
            'type' => rtrim((string) config('api.problem_type_base_uri', '/problems'), '/').'/'.$code,
            'title' => ucfirst(str_replace('_', ' ', $code)),
            'status' => $status,
            'code' => $code,
            'detail' => $message,
            'error' => ['code' => $code, 'message' => $message],
        ], $status, ['Content-Type' => 'application/problem+json']);
    }
}
