<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\Query\GetBusinessAccountBalance;

use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Shipments\Application\Contract\ShipmentBalanceReader;
use Logistics\Shipments\Application\ReadModel\ShipmentBalanceView;
use Logistics\Shipments\Domain\Exception\ShipmentsException;

/**
 * Saldo «x de n» por cuenta B2B: resuelve los envíos de la cuenta (por `business_account_id`) y devuelve el
 * saldo de cada uno, en el mismo orden (más recientes primero).
 *
 * @implements QueryHandler<GetBusinessAccountBalance, list<ShipmentBalanceView>>
 */
final class GetBusinessAccountBalanceHandler implements QueryHandler
{
    public function __construct(
        private readonly ShipmentBalanceReader $balances,
    ) {}

    /**
     * @return list<ShipmentBalanceView>
     */
    public function handle(Query $query): array
    {
        if (!$query instanceof GetBusinessAccountBalance) {
            throw ShipmentsException::because('GetBusinessAccountBalanceHandler solo maneja GetBusinessAccountBalance');
        }

        $ids = $this->balances->shipmentIdsForBusinessAccount($query->businessAccountId);
        if ($ids === []) {
            return [];
        }

        $byId = $this->balances->forShipmentIds($ids);

        // Conserva el orden de $ids (más recientes primero); omite envíos sin bultos (no aparecen en $byId).
        $ordered = [];
        foreach ($ids as $id) {
            if (isset($byId[$id])) {
                $ordered[] = $byId[$id];
            }
        }

        return $ordered;
    }
}
