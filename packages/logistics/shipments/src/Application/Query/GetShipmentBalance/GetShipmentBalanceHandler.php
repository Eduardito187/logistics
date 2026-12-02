<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\Query\GetShipmentBalance;

use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Shipments\Application\Contract\ShipmentBalanceReader;
use Logistics\Shipments\Application\ReadModel\ShipmentBalanceView;
use Logistics\Shipments\Domain\Exception\ShipmentsException;

/**
 * @implements QueryHandler<GetShipmentBalance, ?ShipmentBalanceView>
 */
final class GetShipmentBalanceHandler implements QueryHandler
{
    public function __construct(
        private readonly ShipmentBalanceReader $balances,
    ) {}

    public function handle(Query $query): ?ShipmentBalanceView
    {
        if (!$query instanceof GetShipmentBalance) {
            throw ShipmentsException::because('GetShipmentBalanceHandler solo maneja GetShipmentBalance');
        }

        $id = trim($query->shipmentId);
        if ($id === '') {
            return null;
        }

        return $this->balances->forShipmentIds([$id])[$id] ?? null;
    }
}
