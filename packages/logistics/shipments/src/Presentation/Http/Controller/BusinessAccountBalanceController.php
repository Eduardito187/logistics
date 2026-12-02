<?php

declare(strict_types=1);

namespace Logistics\Shipments\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shipments\Application\Query\GetBusinessAccountBalance\GetBusinessAccountBalance;
use Logistics\Shipments\Application\ReadModel\ShipmentBalanceView;
use Logistics\Shipments\Presentation\Http\Support\JsonEnvelope;

/**
 * Puerta app (OLA 4.5): saldo «x de n» (backorder) por CUENTA B2B: el saldo de cada envío de la cuenta, con
 * el total consolidado (bultos entregados vs pendientes). Es la vista «pendiente de entregas de x o n» por
 * cliente mayorista/corporativo. Solo oficina (admin/supervisor/planificador) por el middleware de la ruta.
 */
final class BusinessAccountBalanceController
{
    use JsonEnvelope;

    public function __construct(
        private readonly QueryBus $queryBus,
    ) {}

    public function __invoke(string $account): JsonResponse
    {
        /** @var list<ShipmentBalanceView> $balances */
        $balances = $this->queryBus->ask(new GetBusinessAccountBalance($account));

        $totalUnits = 0;
        $deliveredUnits = 0;
        $pendingUnits = 0;
        $shipments = [];
        foreach ($balances as $balance) {
            $totalUnits += $balance->totalUnits;
            $deliveredUnits += $balance->deliveredUnits;
            $pendingUnits += $balance->pendingUnits;
            $shipments[] = $balance->toArray();
        }

        return $this->data([
            'business_account_id' => $account,
            'total_units' => $totalUnits,
            'delivered_units' => $deliveredUnits,
            'pending_units' => $pendingUnits,
            'shipment_count' => count($shipments),
            'shipments' => $shipments,
        ]);
    }
}
