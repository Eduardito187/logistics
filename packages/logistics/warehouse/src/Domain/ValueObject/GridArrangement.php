<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\ValueObject;

use Logistics\Warehouse\Domain\Exception\WarehouseException;

/**
 * Parámetros del generador automático de bins en grilla (OLA VI, F11.1): el tamaño de cada bin (ancho w,
 * fondo d, alto h), la separación entre bins de una misma fila (`gap`), el ancho del pasillo entre filas
 * (`aisle`), el margen perimetral contra las paredes del nodo (`margin`) y, opcional, la capacidad de cada
 * bin (peso y volumen máximos). Cada medida va en METROS.
 *
 * PHP puro, inmutable (`final readonly`). Lo consume WarehouseGridPlanner para colocar los bins sin
 * coordenadas dentro de la envolvente del nodo, sin tocar nada de Laravel.
 */
final readonly class GridArrangement
{
    /** Capacidad de peso (kg) del bin, o null. Se deriva de la {@see BinCapacity} y la lee el planner. */
    public ?float $maxWeightKg;

    /** Capacidad de volumen (m³) del bin, o null. Se deriva de la {@see BinCapacity} y la lee el planner. */
    public ?float $maxVolumeM3;

    private function __construct(
        public float $binWidth,
        public float $binDepth,
        public float $binHeight,
        public float $gap,
        public float $aisle,
        public float $margin,
        ?BinCapacity $capacity,
    ) {
        $this->maxWeightKg = $capacity?->maxWeightKg;
        $this->maxVolumeM3 = $capacity?->maxVolumeM3;
    }

    /**
     * Construye los parámetros validando rangos. Los tamaños del bin son estrictamente positivos; las
     * separaciones y el margen son no-negativos; la capacidad, si se indica, la valida {@see BinCapacity}.
     */
    public static function of(
        float $binWidth,
        float $binDepth,
        float $binHeight,
        float $gap = 0.1,
        float $aisle = 2.0,
        float $margin = 1.0,
        ?BinCapacity $capacity = null,
    ): self {
        return new self(
            self::positive($binWidth, 'ancho del bin'),
            self::positive($binDepth, 'fondo del bin'),
            self::positive($binHeight, 'alto del bin'),
            self::nonNegative($gap, 'separación entre bins'),
            self::nonNegative($aisle, 'ancho del pasillo'),
            self::nonNegative($margin, 'margen perimetral'),
            $capacity,
        );
    }

    private static function positive(float $value, string $label): float
    {
        if (!is_finite($value) || $value <= 0.0) {
            throw WarehouseException::because("El {$label} debe ser mayor a 0.");
        }

        return $value;
    }

    private static function nonNegative(float $value, string $label): float
    {
        if (!is_finite($value) || $value < 0.0) {
            throw WarehouseException::because("La {$label} no puede ser negativa.");
        }

        return $value;
    }
}
