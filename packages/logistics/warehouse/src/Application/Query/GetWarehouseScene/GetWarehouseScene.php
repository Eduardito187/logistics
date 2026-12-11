<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\GetWarehouseScene;

use Logistics\Shared\Application\Query\Query;

/**
 * Pide la ESCENA del gemelo 3D de un nodo (RT-002): lo mínimo para pintarlo —posición, tamaño, color por bin—
 * ya teselado por regiones (DX-001). Reusa el layout cacheado (W-068) y lo reduce; no es un segundo camino de
 * lectura a la base.
 *
 * - `colorMode`: qué métrica colorea (occupancy | rotation | aging); se sanea en el handler.
 * - `cellSizeM`: lado de la celda del teselado, en metros.
 * - `chunkCol`/`chunkRow`: si ambos vienen, la escena trae SOLO ese chunk (streaming); null = toda la escena.
 */
final readonly class GetWarehouseScene implements Query
{
    public function __construct(
        public string $nodeId,
        public string $colorMode,
        public float $cellSizeM,
        public ?int $chunkCol = null,
        public ?int $chunkRow = null,
    ) {}
}
