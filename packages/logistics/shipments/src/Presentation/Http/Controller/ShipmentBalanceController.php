<?php

declare(strict_types=1);

namespace Logistics\Shipments\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shipments\Application\Query\CheckShipmentScope\CheckShipmentScope;
use Logistics\Shipments\Application\Query\GetShipmentBalance\GetShipmentBalance;
use Logistics\Shipments\Application\ReadModel\ShipmentBalanceView;
use Logistics\Shipments\Application\ReadModel\ShipmentScopeDecision;
use Logistics\Shipments\Presentation\Http\Support\JsonEnvelope;
use Logistics\Shipments\Presentation\Http\Support\ScopeActorResolver;

/**
 * Puerta app (OLA 4.5): saldo «x de n» (backorder) de UN pedido/envío: entregado vs pendiente por SKU/bulto.
 *
 * Alcance por rol (server-side, como la ficha del envío): un envío fuera del alcance del usuario responde
 * 403 con su `code`. 404 si el envío no existe o no tiene bultos.
 */
final class ShipmentBalanceController
{
    use JsonEnvelope;

    public function __construct(
        private readonly QueryBus $queryBus,
    ) {}

    public function __invoke(Request $request, string $shipment): JsonResponse
    {
        /** @var ShipmentScopeDecision $decision */
        $decision = $this->queryBus->ask(new CheckShipmentScope(ScopeActorResolver::fromUser($request->user()), shipmentIds: [$shipment]));
        if (!$decision->allowed) {
            return $this->error((string) $decision->message, 403, $decision->code);
        }

        /** @var ShipmentBalanceView|null $balance */
        $balance = $this->queryBus->ask(new GetShipmentBalance($shipment));
        if ($balance === null) {
            return $this->error("Shipment {$shipment} not found", 404);
        }

        return $this->data($balance->toArray());
    }
}
