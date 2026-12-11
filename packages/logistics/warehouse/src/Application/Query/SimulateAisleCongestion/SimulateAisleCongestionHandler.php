<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\SimulateAisleCongestion;

use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;
use Logistics\Warehouse\Domain\Service\AisleCongestionSimulator;

/**
 * Corre la simulación de congestión (AI-003) sobre el layout cacheado del nodo (W-068): estima por pasillo y
 * el cuello de botella del muelle, con el perfil de demanda pedido (o el de por defecto). Cómputo del dominio
 * puro ({@see AisleCongestionSimulator}).
 *
 * @implements QueryHandler<SimulateAisleCongestion, AisleCongestionView>
 */
final readonly class SimulateAisleCongestionHandler implements QueryHandler
{
    public function __construct(
        private WarehouseQueryStore $store,
        private AisleCongestionSimulator $simulator,
    ) {}

    public function handle(Query $query): AisleCongestionView
    {
        assert($query instanceof SimulateAisleCongestion);

        $bins = $this->store->warehouseLayout($query->nodeId)['bins'];

        $aisles = $this->simulator->simulate($bins, $query->profile);
        $dock = $this->simulator->dockBottleneck($bins, max(1, $query->dockDoors), $query->profile);

        return new AisleCongestionView(
            $query->nodeId,
            array_slice($aisles, 0, max(1, $query->limit)),
            $dock,
        );
    }
}
