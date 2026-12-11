<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Service;

use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\ValueObject\BinCapacity;
use Logistics\Warehouse\Domain\ValueObject\BinGeometry;
use Logistics\Warehouse\Domain\ValueObject\LocationPath;
use Logistics\Warehouse\Domain\ValueObject\PlannedBin;

/**
 * Convierte el PLANO dibujado en el diseñador visual del almacén (vista de planta, por módulos/celdas) en la
 * lista de bins a materializar: una ubicación por cada NIVEL de cada celda marcada como rack. PHP puro, sin
 * Laravel ni Eloquent (servicio de dominio, igual que WarehouseGridPlanner).
 *
 * Modelo de coordenadas (metros), coherente con el visor 3D: X = ancho (columna), Y = profundidad (fila),
 * Z = alto (nivel). La celda (col, row) ocupa el cuadrado [col·cellSize, (col+1)·cellSize] × [row·cellSize,
 * (row+1)·cellSize]; las celdas NO marcadas quedan como pasillo (espacio vacío). Cada nivel apila
 * `levelHeight` metros. El código es determinista `Z-PP-RR-NN` (zona, pasillo=col+1, posición=fila+1,
 * nivel), de modo que reconstruir el mismo plano produce los MISMOS códigos (idempotente).
 */
final readonly class WarehouseBlueprintPlanner
{
    /** Tope de bins de un plano, para que un dibujo enorme no genere millones de ubicaciones por error. */
    private const MAX_BINS = 5000;

    /**
     * Planifica los bins del plano. Cada celda de `$rackCells` ({col, row}, base 0) genera `$levels`
     * ubicaciones apiladas. Devuelve la lista en orden estable (celda, luego nivel).
     *
     * @param  list<array{col: int, row: int}> $rackCells celdas marcadas como rack (base 0), sin repetir
     * @return list<PlannedBin>
     */
    public function plan(
        string $zone,
        int $cols,
        int $rows,
        float $cellSize,
        int $levels,
        float $levelHeight,
        array $rackCells,
        BinCapacity $capacity,
    ): array {
        $zone = strtoupper(trim($zone));
        if ($zone === '') {
            $zone = 'A';
        }
        if ($cols < 1 || $rows < 1) {
            throw WarehouseException::because('El almacén necesita al menos una celda de ancho y de fondo.');
        }
        if ($cellSize <= 0.0) {
            throw WarehouseException::because('El tamaño de celda debe ser mayor a 0.');
        }
        if ($levels < 1) {
            throw WarehouseException::because('El rack necesita al menos un nivel.');
        }
        if ($levelHeight <= 0.0) {
            throw WarehouseException::because('La altura de nivel debe ser mayor a 0.');
        }
        if ($rackCells === []) {
            throw WarehouseException::because('Marcá al menos una celda como rack antes de construir.');
        }
        if (count($rackCells) * $levels > self::MAX_BINS) {
            throw WarehouseException::because('El plano supera el máximo de ubicaciones; reducí celdas o niveles.');
        }

        // Dedupe de celdas (clave "col,row"): un plano con una celda repetida no duplica ubicaciones.
        $seen = [];
        $planned = [];
        foreach ($rackCells as $cell) {
            $col = $cell['col'];
            $row = $cell['row'];
            if ($col < 0 || $col >= $cols || $row < 0 || $row >= $rows) {
                throw WarehouseException::because('Una celda del plano cae fuera del almacén.');
            }
            $key = $col.','.$row;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            for ($lv = 1; $lv <= $levels; $lv++) {
                $aisle = str_pad((string) ($col + 1), 2, '0', STR_PAD_LEFT);
                $rack = str_pad((string) ($row + 1), 2, '0', STR_PAD_LEFT);
                $bin = str_pad((string) $lv, 2, '0', STR_PAD_LEFT);
                $code = "{$zone}-{$aisle}-{$rack}-{$bin}";

                $planned[] = new PlannedBin(
                    $code,
                    LocationPath::of($zone, $aisle, $rack, $bin),
                    BinGeometry::of(
                        $col * $cellSize,
                        $row * $cellSize,
                        ($lv - 1) * $levelHeight,
                        $cellSize,
                        $cellSize,
                        $levelHeight,
                        $capacity->maxWeightKg,
                        $capacity->maxVolumeM3,
                    ),
                );
            }
        }

        return $planned;
    }
}
