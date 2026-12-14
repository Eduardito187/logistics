<?php

declare(strict_types=1);

namespace Logistics\Labels\Application\Query\GetOrderLabelIds;

use Logistics\Labels\Application\Contract\OrderLabelIdsReader;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * @implements QueryHandler<GetOrderLabelIds, list<string>>
 */
final readonly class GetOrderLabelIdsHandler implements QueryHandler
{
    public function __construct(
        private OrderLabelIdsReader $reader,
    ) {}

    /**
     * @return list<string>
     */
    public function handle(Query $query): array
    {
        assert($query instanceof GetOrderLabelIds);

        return $this->reader->labelIdsOfOrder($query->orderReference);
    }
}
