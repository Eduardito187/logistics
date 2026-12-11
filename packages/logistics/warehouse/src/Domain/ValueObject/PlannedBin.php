<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

/**
 * Un bin planificado por el diseñador visual del almacén (vista de planta): el código legible, la ruta
 * física y la geometría (posición + tamaño) que le toca a UNA ubicación de UN nivel de UNA celda de rack.
 *
 * PHP puro, inmutable. Lo produce WarehouseBlueprintPlanner a partir del plano dibujado y lo consume el
 * handler para dar de alta la ubicación (si no existe) y persistir su geometría en batch. No conoce Eloquent.
 */
final readonly class PlannedBin
{
    public function __construct(
        public string $code,
        public LocationPath $path,
        public BinGeometry $geometry,
    ) {}
}
