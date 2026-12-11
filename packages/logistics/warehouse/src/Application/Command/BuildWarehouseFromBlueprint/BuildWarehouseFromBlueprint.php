<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Command\BuildWarehouseFromBlueprint;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de MATERIALIZAR el plano dibujado en el diseñador visual del almacén (vista de planta por
 * módulos): fija la envolvente del nodo y da de alta/posiciona las ubicaciones reales de cada celda marcada
 * como rack (una por nivel). El resto de celdas quedan como pasillo (espacio vacío).
 *
 * Es ADITIVO e IDEMPOTENTE: las ubicaciones se identifican por un código determinista derivado de la celda
 * (`Z-PP-RR-NN`); reconstruir el mismo plano no duplica nada (crea las que falten, reubica las existentes).
 * Quitar una celda y reconstruir NO borra las ubicaciones ya creadas (operación no destructiva); para eso
 * hay una acción de limpieza aparte.
 *
 * @param list<array{col: int, row: int}> $rackCells celdas marcadas como rack (base 0)
 */
final readonly class BuildWarehouseFromBlueprint implements Command
{
    /**
     * @param list<array{col: int, row: int}> $rackCells
     */
    public function __construct(
        public string $nodeId,
        public int $cols,
        public int $rows,
        public float $cellSize,
        public int $levels,
        public float $levelHeight,
        public array $rackCells,
        public ?int $exitCol = null,
        public ?int $exitRow = null,
        public string $zone = 'A',
        public ?float $maxWeightKg = null,
        public ?float $maxVolumeM3 = null,
    ) {}
}
