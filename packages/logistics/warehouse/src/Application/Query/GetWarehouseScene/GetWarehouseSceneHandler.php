<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetWarehouseScene;

use DateTimeImmutable;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Warehouse\Application\Query\Scene\SceneBuilder;
use Logistics\Warehouse\Application\Query\Scene\SceneColorizer;
use Logistics\Warehouse\Application\Query\Scene\SceneTiler;
use Logistics\Warehouse\Application\Query\Scene\WarehouseSceneView;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;

/**
 * Construye la escena del gemelo a partir del layout cacheado del nodo (RT-002 / DX-001): lee
 * `warehouseLayout` (ya pasa por la caché W-068) y lo reduce con el teselador y el colorizador del modo
 * pedido. Un solo filtro de chunk si vienen col y row.
 *
 * @implements QueryHandler<GetWarehouseScene, WarehouseSceneView>
 */
final readonly class GetWarehouseSceneHandler implements QueryHandler
{
    public function __construct(
        private WarehouseQueryStore $store,
    ) {}

    public function handle(Query $query): WarehouseSceneView
    {
        assert($query instanceof GetWarehouseScene);

        $builder = new SceneBuilder(
            SceneTiler::withCellSize($query->cellSizeM),
            new SceneColorizer($query->colorMode),
        );

        $chunk = $query->chunkCol !== null && $query->chunkRow !== null
            ? ['col' => $query->chunkCol, 'row' => $query->chunkRow]
            : null;

        return $builder->build(
            $query->nodeId,
            $this->store->warehouseLayout($query->nodeId),
            new DateTimeImmutable,
            $chunk,
        );
    }
}
