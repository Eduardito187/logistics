<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

/**
 * Resultado de colocar UN bin en la grilla automática (OLA VI, F11.1): la identidad de la ubicación y la
 * geometría (posición + tamaño + capacidad) que le toca dentro de la envolvente del nodo.
 *
 * PHP puro, inmutable. Lo produce WarehouseGridPlanner y lo persiste el repositorio en un ÚNICO batch (sin
 * un UPDATE por bin), por lo que no carga agregados ni emite eventos: es configuración del gemelo 3D.
 */
final readonly class GridPlacement
{
    public function __construct(
        public string $locationId,
        public BinGeometry $geometry,
    ) {}
}
