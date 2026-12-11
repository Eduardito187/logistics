<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\Scene;

/**
 * Resultado del export glTF (DX-002): el documento glTF listo para servir/descargar y sus stats (cuántos bins
 * se incluyeron, cuántos materiales y si se truncó por el tope). Primitivo puro.
 */
final readonly class WarehouseSceneGltfView
{
    /**
     * @param array<string, mixed>                                $gltf
     * @param array{nodes: int, materials: int, truncated: bool} $stats
     */
    public function __construct(
        public array $gltf,
        public array $stats,
    ) {}
}
