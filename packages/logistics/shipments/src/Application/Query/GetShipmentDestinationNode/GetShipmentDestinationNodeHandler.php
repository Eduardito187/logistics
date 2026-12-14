<?php

declare(strict_types=1);

namespace Logistics\Shipments\Application\Query\GetShipmentDestinationNode;

use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Shipments\Application\Contract\ShipmentDispatchFactsReader;

/**
 * @implements QueryHandler<GetShipmentDestinationNode, string|null>
 */
final readonly class GetShipmentDestinationNodeHandler implements QueryHandler
{
    public function __construct(
        private ShipmentDispatchFactsReader $reader,
    ) {}

    public function handle(Query $query): ?string
    {
        assert($query instanceof GetShipmentDestinationNode);

        return $this->reader->destinationNodeOf($query->shipmentId);
    }
}
