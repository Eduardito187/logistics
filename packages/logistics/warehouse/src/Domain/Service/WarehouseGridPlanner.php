<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Service;

use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Domain\ValueObject\BinGeometry;
use Logistics\Warehouse\Domain\ValueObject\GridArrangement;
use Logistics\Warehouse\Domain\ValueObject\GridPlacement;
use Logistics\Warehouse\Domain\ValueObject\NodeLayout;

/**
 * Planificador de la grilla automática de bins (OLA VI, F11.1): dado la envolvente del nodo, la lista de
 * ubicaciones SIN coordenadas y los parámetros de la grilla, calcula la posición de cada bin dentro de la
 * envolvente (pasillos × filas × niveles). PHP puro y DETERMINISTA (mismas entradas → mismas posiciones);
 * no consulta nada ni usa Laravel.
 *
 * Ejes (coherentes con el visor 3D): X = ancho del nodo (columnas de bins), Y = fondo (filas separadas por
 * pasillos), Z = alto (niveles de estantería apilados). Cada bin se coloca por su ESQUINA MÍNIMA; el visor
 * lo centra. Las coordenadas quedan dentro de la envolvente, respetando el margen perimetral.
 */
final class WarehouseGridPlanner
{
    /**
     * Coloca `binIds` en grilla dentro de `envelope` según `arrangement`. El orden de `binIds` fija el
     * orden de llenado (columna → fila → nivel), por lo que el llamador debe pasarlos en un orden estable
     * (p. ej. por código). Lanza si un bin no cabe o si la envolvente no admite todos los bins.
     *
     * @param  list<string>        $binIds ids de ubicación a colocar, en orden de llenado
     * @return list<GridPlacement>
     */
    public function plan(NodeLayout $envelope, array $binIds, GridArrangement $arrangement): array
    {
        if ($binIds === []) {
            return [];
        }

        $columns = $this->countThatFits($envelope->width, $arrangement->margin, $arrangement->binWidth, $arrangement->gap, 'ancho');
        $rows = $this->countThatFits($envelope->depth, $arrangement->margin, $arrangement->binDepth, $arrangement->aisle, 'fondo');
        $levels = $this->levelsThatFit($envelope->height, $arrangement->binHeight);

        $perLevel = $columns * $rows;
        $capacity = $perLevel * $levels;

        $needed = count($binIds);
        if ($needed > $capacity) {
            throw WarehouseException::because(
                "La envolvente del nodo solo admite {$capacity} bins con estas dimensiones, pero hay {$needed} por colocar.",
            );
        }

        $placements = [];
        foreach ($binIds as $index => $locationId) {
            $level = intdiv($index, $perLevel);
            $withinLevel = $index % $perLevel;
            $row = intdiv($withinLevel, $columns);
            $column = $withinLevel % $columns;

            $posX = $arrangement->margin + $column * ($arrangement->binWidth + $arrangement->gap);
            $posY = $arrangement->margin + $row * ($arrangement->binDepth + $arrangement->aisle);
            $posZ = $level * $arrangement->binHeight;

            $placements[] = new GridPlacement(
                $locationId,
                BinGeometry::of(
                    round($posX, 3),
                    round($posY, 3),
                    round($posZ, 3),
                    $arrangement->binWidth,
                    $arrangement->binDepth,
                    $arrangement->binHeight,
                    $arrangement->maxWeightKg,
                    $arrangement->maxVolumeM3,
                ),
            );
        }

        return $placements;
    }

    /**
     * Cuántos bins de lado `size` (con separación `spacing` entre ellos) caben en una dimensión del nodo
     * descontando el margen a ambos lados. Al menos uno debe caber; si no, la envolvente es demasiado chica.
     */
    private function countThatFits(float $dimension, float $margin, float $size, float $spacing, string $label): int
    {
        $available = $dimension - 2 * $margin;
        if ($available < $size) {
            throw WarehouseException::because("El {$label} del nodo es demasiado chico para un bin de ese tamaño.");
        }

        // c bins ocupan c·size + (c−1)·spacing ≤ available ⇒ c ≤ (available + spacing) / (size + spacing).
        return max(1, (int) floor(($available + $spacing) / ($size + $spacing)));
    }

    /**
     * Cuántos niveles de alto `binHeight` caben en el alto del nodo (sin margen vertical). Al menos uno.
     */
    private function levelsThatFit(float $height, float $binHeight): int
    {
        if ($height < $binHeight) {
            throw WarehouseException::because('El alto del nodo es demasiado chico para un bin de ese alto.');
        }

        return max(1, (int) floor($height / $binHeight));
    }
}
