<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetWarehouseSceneGltf;

use Logistics\Shared\Application\Query\Query;
use Logistics\Warehouse\Application\Query\GetWarehouseScene\GetWarehouseScene;

/**
 * Pide el export glTF 2.0 del estado actual del gemelo de un nodo (DX-002): el layout + contenido coloreado,
 * serializado como un documento glTF autocontenido para compartir/offline/VR. Reusa la misma escena que
 * {@see GetWarehouseScene} (sin teselar: el export es
 * del nodo completo).
 */
final readonly class GetWarehouseSceneGltf implements Query
{
    public function __construct(
        public string $nodeId,
        public string $colorMode,
        public float $cellSizeM,
    ) {}
}
