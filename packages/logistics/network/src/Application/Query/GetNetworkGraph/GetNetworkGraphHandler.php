<?php

declare(strict_types=1);

namespace Logistics\Network\Application\Query\GetNetworkGraph;

use Logistics\Network\Application\Contract\NetworkGraphReader;
use Logistics\Network\Application\ReadModel\NetworkGraphView;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;

/**
 * Devuelve el grafo de la red como modelo de lectura. Delega en el lector de Infrastructure (query builder);
 * no hidrata agregados ni se acopla a otros contextos por composer.
 *
 * @implements QueryHandler<GetNetworkGraph, NetworkGraphView>
 */
final readonly class GetNetworkGraphHandler implements QueryHandler
{
    public function __construct(private NetworkGraphReader $reader) {}

    public function handle(Query $query): NetworkGraphView
    {
        assert($query instanceof GetNetworkGraph);

        return $this->reader->graph();
    }
}
