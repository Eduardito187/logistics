<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetWarehouseSceneGltf;

use DateTimeImmutable;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryHandler;
use Logistics\Warehouse\Application\Query\Scene\SceneBuilder;
use Logistics\Warehouse\Application\Query\Scene\SceneColorizer;
use Logistics\Warehouse\Application\Query\Scene\SceneGltfBuilder;
use Logistics\Warehouse\Application\Query\Scene\SceneTiler;
use Logistics\Warehouse\Application\Query\Scene\WarehouseSceneGltfView;
use Logistics\Warehouse\Domain\Contract\WarehouseQueryStore;

/**
 * Serializa la escena del gemelo a glTF 2.0 (DX-002): arma la MISMA escena del nodo (sin filtro de chunk) y la
 * pasa al {@see SceneGltfBuilder}. Reusa el layout cacheado (W-068).
 *
 * @implements QueryHandler<GetWarehouseSceneGltf, WarehouseSceneGltfView>
 */
final readonly class GetWarehouseSceneGltfHandler implements QueryHandler
{
    public function __construct(
        private WarehouseQueryStore $store,
    ) {}

    public function handle(Query $query): WarehouseSceneGltfView
    {
        assert($query instanceof GetWarehouseSceneGltf);

        $scene = (new SceneBuilder(
            SceneTiler::withCellSize($query->cellSizeM),
            new SceneColorizer($query->colorMode),
        ))->build(
            $query->nodeId,
            $this->store->warehouseLayout($query->nodeId),
            new DateTimeImmutable,
        );

        $gltf = new SceneGltfBuilder;

        return new WarehouseSceneGltfView($gltf->build($scene), $gltf->stats($scene));
    }
}
