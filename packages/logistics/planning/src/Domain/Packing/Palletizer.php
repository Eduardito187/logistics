<?php

declare(strict_types=1);

namespace Logistics\Planning\Domain\Packing;

use Logistics\Planning\Domain\ValueObject\PackedBox;

/**
 * Paletizado de la estiba (TR-007): agrupa las cajas YA UBICADAS (PackedBox del TruckLoadPlanner) en
 * TARIMAS (pallets) y distingue lo que queda SUELTO. Permite ver y planificar la carga mezclando bultos
 * sueltos con tarimas armadas.
 *
 * Algoritmo (determinista, PHP puro, sin I/O): se divide el piso del cajón en una grilla de celdas del
 * tamaño de la huella de la tarima (por defecto 120×100 cm). Cada caja se asigna a la celda que contiene el
 * CENTRO de su huella; una celda con al menos una caja es una tarima. Una caja cuya huella no entra en la
 * huella de la tarima (ni girada 90°) NO se puede paletizar y queda SUELTA. Cada tarima reporta su pila
 * (altura, peso, cantidad) y marca `overHeight` si la pila supera la altura máxima admitida.
 *
 * GOTCHA de unidades: cada medida en CENTÍMETROS, igual que PackedBox y el cajón. Determinista: misma entrada →
 * misma agrupación, ordenada por celda (y, luego x) para estabilidad.
 */
final readonly class Palletizer
{
    /** Huella estándar de tarima (cm): 120×100, la más común en la operación. */
    public const float DEFAULT_FOOTPRINT_LENGTH_CM = 120.0;

    public const float DEFAULT_FOOTPRINT_WIDTH_CM = 100.0;

    /** Altura máxima apilable sobre una tarima (cm) antes de avisar que conviene repartir. */
    public const float DEFAULT_MAX_STACK_HEIGHT_CM = 180.0;

    /** Tolerancia en coma flotante (cm). */
    private const float EPSILON = 0.01;

    /**
     * Agrupa las cajas en tarimas y deja aparte las sueltas.
     *
     * @param  list<PackedBox>                                      $boxes cajas ya ubicadas (del plan de carga)
     * @return array{pallets: list<Pallet>, loose: list<PackedBox>}
     */
    public function palletize(
        array $boxes,
        float $footprintLengthCm = self::DEFAULT_FOOTPRINT_LENGTH_CM,
        float $footprintWidthCm = self::DEFAULT_FOOTPRINT_WIDTH_CM,
        float $maxStackHeightCm = self::DEFAULT_MAX_STACK_HEIGHT_CM,
    ): array {
        if ($footprintLengthCm <= 0.0 || $footprintWidthCm <= 0.0) {
            return ['pallets' => [], 'loose' => array_values($boxes)];
        }

        /** @var array<string, list<PackedBox>> $cells */
        $cells = [];
        /** @var list<PackedBox> $loose */
        $loose = [];

        foreach ($boxes as $box) {
            if (!$this->fitsFootprint($box, $footprintLengthCm, $footprintWidthCm)) {
                $loose[] = $box; // bulto demasiado grande para una tarima: va suelto.

                continue;
            }
            $col = (int) floor($box->centerX() / $footprintLengthCm);
            $row = (int) floor($box->centerY() / $footprintWidthCm);
            $key = $col.':'.$row;
            $cells[$key] ??= [];
            $cells[$key][] = $box;
        }

        // Orden estable de celdas: por fila (y) y luego columna (x), para numerar las tarimas de forma
        // reproducible (fondo-izquierda primero).
        uksort($cells, static function (string $a, string $b): int {
            [$ax, $ay] = array_map('intval', explode(':', $a));
            [$bx, $by] = array_map('intval', explode(':', $b));

            return [$ay, $ax] <=> [$by, $bx];
        });

        /** @var list<Pallet> $pallets */
        $pallets = [];
        $index = 0;
        foreach ($cells as $cellBoxes) {
            $index++;
            $pallets[] = $this->buildPallet($index, $cellBoxes, $footprintLengthCm, $footprintWidthCm, $maxStackHeightCm);
        }

        return ['pallets' => $pallets, 'loose' => $loose];
    }

    /**
     * ¿La huella de la caja entra en la huella de la tarima, en alguna de sus dos orientaciones?
     */
    private function fitsFootprint(PackedBox $box, float $footprintLengthCm, float $footprintWidthCm): bool
    {
        $fitsStraight = $box->l <= $footprintLengthCm + self::EPSILON && $box->w <= $footprintWidthCm + self::EPSILON;
        $fitsRotated = $box->w <= $footprintLengthCm + self::EPSILON && $box->l <= $footprintWidthCm + self::EPSILON;

        return $fitsStraight || $fitsRotated;
    }

    /**
     * Arma una tarima a partir de las cajas de una celda: esquina mínima de la celda, altura apilada, peso y
     * cantidad; marca si la pila supera la altura máxima.
     *
     * @param list<PackedBox> $cellBoxes
     */
    private function buildPallet(
        int $index,
        array $cellBoxes,
        float $footprintLengthCm,
        float $footprintWidthCm,
        float $maxStackHeightCm,
    ): Pallet {
        $minX = null;
        $minY = null;
        $topZ = 0.0;
        $weight = 0.0;
        foreach ($cellBoxes as $box) {
            $minX = $minX === null ? $box->x : min($minX, $box->x);
            $minY = $minY === null ? $box->y : min($minY, $box->y);
            $topZ = max($topZ, $box->z + $box->h);
            $weight += $box->weightKg;
        }

        // Ordena las cajas de la tarima por su orden de carga para una vista/hoja coherente.
        $ordered = $cellBoxes;
        usort($ordered, static fn (PackedBox $a, PackedBox $b): int => $a->loadOrder <=> $b->loadOrder);

        return new Pallet(
            index: $index,
            x: $minX ?? 0.0,
            y: $minY ?? 0.0,
            footprintLengthCm: $footprintLengthCm,
            footprintWidthCm: $footprintWidthCm,
            stackHeightCm: $topZ,
            weightKg: $weight,
            overHeight: $topZ > $maxStackHeightCm + self::EPSILON,
            boxes: $ordered,
        );
    }
}
