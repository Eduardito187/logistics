<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Application\Query\Scene;

/**
 * Teselado espacial de la escena del gemelo (DX-001): divide el piso del nodo en una grilla de celdas
 * cuadradas de `cellSize` metros y asigna cada bin colocado a su chunk (col, row). Habilita servir la escena
 * por regiones (streaming futuro, E3D-011): el cliente pide primero el manifiesto de chunks y luego solo los
 * que la cámara necesita.
 *
 * PHP puro, sin estado: opera sobre primitivos (coordenadas en METROS, la unidad del almacén; ver el gotcha
 * cm↔m). Octane-safe: nada se memoiza entre llamadas. El origen de la grilla es la esquina mínima observada
 * (de la envolvente si existe, si no del bounding box de los bins), así los índices de chunk son estables
 * para un mismo layout.
 */
final readonly class SceneTiler
{
    /** Tamaño de celda por defecto (m) si la config/el parámetro no da uno válido. */
    public const float DEFAULT_CELL_SIZE_M = 10.0;

    /** Tamaño mínimo de celda (m): evita una grilla degenerada (millones de chunks) por un valor absurdo. */
    private const float MIN_CELL_SIZE_M = 1.0;

    public function __construct(
        private float $cellSize,
    ) {}

    /** Construye un teselador con un tamaño de celda saneado (nunca por debajo del mínimo). */
    public static function withCellSize(float $cellSize): self
    {
        return new self($cellSize >= self::MIN_CELL_SIZE_M ? $cellSize : self::DEFAULT_CELL_SIZE_M);
    }

    public function cellSize(): float
    {
        return $this->cellSize;
    }

    /**
     * Asigna un bin (por sus coordenadas de piso x/y en metros) a su chunk, relativo al origen de la grilla.
     *
     * @return array{col: int, row: int}
     */
    public function chunkFor(float $x, float $y, float $originX, float $originY): array
    {
        return [
            'col' => (int) floor(($x - $originX) / $this->cellSize),
            'row' => (int) floor(($y - $originY) / $this->cellSize),
        ];
    }

    /**
     * Origen de la grilla: esquina mínima (x, y) de la envolvente del nodo si se conoce, si no la esquina
     * mínima del bounding box de los bins colocados. Con la escena vacía y sin envolvente, el origen es (0, 0).
     *
     * @param  list<array{x: float, y: float}> $points coordenadas de piso de los bins colocados
     * @return array{x: float, y: float}
     */
    public function origin(?float $envelopeWidth, ?float $envelopeDepth, array $points): array
    {
        // La envolvente se dibuja desde el origen (0,0): si existe, la grilla arranca ahí.
        if ($envelopeWidth !== null && $envelopeDepth !== null) {
            return ['x' => 0.0, 'y' => 0.0];
        }

        if ($points === []) {
            return ['x' => 0.0, 'y' => 0.0];
        }

        $minX = null;
        $minY = null;
        foreach ($points as $point) {
            $minX = $minX === null ? $point['x'] : min($minX, $point['x']);
            $minY = $minY === null ? $point['y'] : min($minY, $point['y']);
        }

        return ['x' => (float) $minX, 'y' => (float) $minY];
    }

    /**
     * Cantidad de columnas y filas necesarias para cubrir un ancho/profundidad (m) con la celda vigente;
     * al menos 1 de cada una.
     *
     * @return array{cols: int, rows: int}
     */
    public function dimensions(float $width, float $depth): array
    {
        return [
            'cols' => max(1, (int) ceil($width / $this->cellSize)),
            'rows' => max(1, (int) ceil($depth / $this->cellSize)),
        ];
    }
}
