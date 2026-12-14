<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\Query\GetOrderDispatchFacts;

use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Shipments\Application\Contract\ShipmentDispatchFactsReader;
use Logistics\Shipments\Application\ReadModel\ShipmentDispatchFactView;

/**
 * @implements QueryHandler<GetOrderDispatchFacts, list<ShipmentDispatchFactView>>
 */
final readonly class GetOrderDispatchFactsHandler implements QueryHandler
{
    public function __construct(
        private ShipmentDispatchFactsReader $reader,
    ) {}

    /**
     * @return list<ShipmentDispatchFactView>
     */
    public function handle(Query $query): array
    {
        assert($query instanceof GetOrderDispatchFacts);

        return $this->reader->factsForOrder($query->orderReference);
    }
}
