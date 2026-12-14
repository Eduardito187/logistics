<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetLocationNode;

use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Warehouse\Application\Contract\LocationNodeReader;

/**
 * @implements QueryHandler<GetLocationNode, string|null>
 */
final readonly class GetLocationNodeHandler implements QueryHandler
{
    public function __construct(
        private LocationNodeReader $reader,
    ) {}

    public function handle(Query $query): ?string
    {
        assert($query instanceof GetLocationNode);

        return $this->reader->nodeForLocation($query->locationId);
    }
}
