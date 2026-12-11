<?php

declare(strict_types=1);

namespace Logistics\Planning\Domain\Packing;

use Logistics\Planning\Domain\ValueObject\PackedBox;

/**
 * Un pallet de la estiba (TR-007): un grupo de cajas ya ubicadas que comparten la misma celda de piso del
 * cajón (una tarima), con su esquina mínima, su huella, su altura apilada total y su peso. Lo arma el
 * Palletizer agrupando las cajas por celda de tarima.
 *
 * Todas las medidas en CENTÍMETROS (ejes del cajón: x largo, y ancho, z alto). `overHeight` marca que la
 * pila supera la altura máxima admitida para una tarima (hay que repartir en dos). Dato puro, inmutable.
 */
final readonly class Pallet
{
    /**
     * @param list<PackedBox> $boxes cajas sobre esta tarima, en orden de carga
     */
    public function __construct(
        /** Número de tarima (1-based), estable por orden de celda. */
        public int $index,
        /** Esquina mínima de la celda de la tarima (cm). */
        public float $x,
        public float $y,
        /** Huella de la tarima (cm). */
        public float $footprintLengthCm,
        public float $footprintWidthCm,
        /** Altura total apilada sobre la tarima (cm): la cara superior más alta de sus cajas. */
        public float $stackHeightCm,
        /** Peso total de las cajas de la tarima (kg). */
        public float $weightKg,
        public bool $overHeight,
        public array $boxes,
    ) {}

    /** Cantidad de cajas sobre la tarima. */
    public function boxCount(): int
    {
        return count($this->boxes);
    }

    /**
     * Forma primitiva para la vista / el read model.
     *
     * @return array{index: int, x: float, y: float, footprint_l_cm: float, footprint_w_cm: float, stack_h_cm: float, weight_kg: float, over_height: bool, box_count: int}
     */
    public function toArray(): array
    {
        return [
            'index' => $this->index,
            'x' => round($this->x, 2),
            'y' => round($this->y, 2),
            'footprint_l_cm' => round($this->footprintLengthCm, 2),
            'footprint_w_cm' => round($this->footprintWidthCm, 2),
            'stack_h_cm' => round($this->stackHeightCm, 2),
            'weight_kg' => round($this->weightKg, 3),
            'over_height' => $this->overHeight,
            'box_count' => $this->boxCount(),
        ];
    }
}
