<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\AutoLayoutNodeBins;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de COLOCAR en grilla automática los bins de un nodo que todavía no tienen coordenadas (OLA VI,
 * F11.1): el generador toma la envolvente ya definida del nodo y arregla sus ubicaciones sin posición en
 * una grilla (columnas × filas con pasillos × niveles) que quepa dentro. El tamaño del bin, las
 * separaciones y el margen son configurables; la capacidad del bin es opcional. Se persiste en una ÚNICA
 * transacción batcheada (clave de la optimización del gemelo 3D).
 */
final readonly class AutoLayoutNodeBins implements Command
{
    public function __construct(
        public string $nodeId,
        public float $binWidth,
        public float $binDepth,
        public float $binHeight,
        public float $gap = 0.1,
        public float $aisle = 2.0,
        public float $margin = 1.0,
        public ?float $maxWeightKg = null,
        public ?float $maxVolumeM3 = null,
    ) {}
}
