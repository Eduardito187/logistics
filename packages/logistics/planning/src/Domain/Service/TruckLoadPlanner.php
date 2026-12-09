<?php

declare(strict_types=1);

namespace Logistics\Planning\Domain\Service;

use Logistics\Planning\Domain\ValueObject\LoadItem;
use Logistics\Planning\Domain\ValueObject\PackedBox;
use Logistics\Planning\Domain\ValueObject\TruckLoadPlan;
use Logistics\Planning\Domain\ValueObject\UnfitBox;

/**
 * Planificador de carga 3D (página "Truck 3D load"): dadas las medidas interiores del cajón de carga
 * (L×A×H) y los bultos a cargar, DECIDE DÓNDE va cada caja y devuelve sus COORDENADAS reales dentro del
 * cajón, además de las que no entran y los totales.
 *
 * Es el complemento del VolumetricPacker: aquel solo dice SÍ/NO cabe; este EMITE las posiciones por caja
 * para dibujarlas en 3D. No reemplaza al VolumetricPacker (que sigue intacto como guarda de factibilidad).
 *
 * Heurística determinista de estantería por capas (shelf/layer packing) en tres ejes del cajón:
 *
 *  - X = LARGO del cajón: las cajas avanzan a lo largo (cursorX).
 *  - Y = ANCHO del cajón: al acabarse el largo, se abre una FILA nueva a lo ancho (rowY).
 *  - Z = ALTO del cajón: al acabarse el ancho, se abre una CAPA nueva en alto (layerZ).
 *
 * Se ordenan los bultos de mayor a menor (primero los más pesados, luego los de mayor volumen) para cargar
 * lo grande/pesado abajo y primero. Se permite rotar la huella 90° en el plano horizontal (nunca de
 * costado: la caja conserva su alto) para aprovechar el espacio. Un bulto más alto que el cajón, o que no
 * entra en ninguna orientación, o que ya no tiene capa disponible, queda como NO colocado (overflow). Un
 * bulto sin las tres medidas no se puede ubicar y queda como NO colocado (sin dimensiones).
 *
 * Es conservador y determinista: dos corridas con la misma entrada dan exactamente el mismo acomodo. PHP
 * puro, sin I/O. Todas las medidas en CENTÍMETROS (igual que el cajón y el catálogo).
 */
final readonly class TruckLoadPlanner
{
    /** Tolerancia para comparar medidas en coma flotante (cm). */
    private const float EPSILON = 0.0001;

    /**
     * Arma el plan de carga. Si el cajón no tiene las tres medidas, no hay geometría posible: todo queda
     * sin colocar (sin dimensiones del cajón) y la ocupación geométrica es null.
     *
     * @param list<LoadItem> $items bultos a cargar (con su cantidad)
     */
    public function plan(
        ?float $cargoLengthCm,
        ?float $cargoWidthCm,
        ?float $cargoHeightCm,
        array $items,
    ): TruckLoadPlan {
        $usedKg = 0.0;
        $usedM3 = 0.0;
        foreach ($items as $item) {
            $weight = $item->weightKg ?? 0.0;
            $usedKg += $weight * $item->quantity;
            $usedM3 += ($item->unitVolumeCm3() * $item->quantity) / 1_000_000.0; // cm³ → m³
        }

        // Sin cajón dibujable (falta alguna medida o es <= 0): no se puede ubicar nada; todo cae a "sin
        // dimensiones del cajón". El chequeo explícito por variable permite a PHPStan afinar los null.
        if ($cargoLengthCm === null || $cargoWidthCm === null || $cargoHeightCm === null
            || $cargoLengthCm <= 0.0 || $cargoWidthCm <= 0.0 || $cargoHeightCm <= 0.0) {
            return new TruckLoadPlan([], $this->groupUnfit($items, UnfitBox::REASON_NO_DIMENSIONS), $usedKg, $usedM3, null);
        }

        $pieces = $this->explode($items);

        /** @var list<PackedBox> $placements */
        $placements = [];
        /** @var array<string, array{sku: string, label: string, quantity: int, reason: string}> $unfit */
        $unfit = [];
        $placedVolumeCm3 = 0.0;

        $cursorX = 0.0;     // largo consumido en la fila actual
        $rowY = 0.0;        // ancho donde arranca la fila actual
        $rowDepth = 0.0;    // ancho de la fila actual (la caja más ancha puesta en ella)
        $layerZ = 0.0;      // alto donde arranca la capa actual
        $layerHeight = 0.0; // alto de la capa actual (la caja más alta puesta en ella)
        $order = 0;

        foreach ($pieces as $piece) {
            // El bulto no tiene medidas: no se ubica (ya se contó su peso/volumen arriba).
            if (!$piece['placeable']) {
                $this->addUnfit($unfit, $piece['sku'], $piece['label'], UnfitBox::REASON_NO_DIMENSIONS);

                continue;
            }

            $l = $piece['l'];
            $w = $piece['w'];
            $h = $piece['h'];

            // El alto es fijo (no se tumba la caja): si no entra en el alto del cajón, es imposible.
            if ($h > $cargoHeightCm + self::EPSILON) {
                $this->addUnfit($unfit, $piece['sku'], $piece['label'], UnfitBox::REASON_OVERFLOW);

                continue;
            }

            $footprint = $this->chooseFootprint($l, $w, $cargoLengthCm, $cargoWidthCm, $cargoLengthCm - $cursorX);
            if ($footprint === null) {
                $this->addUnfit($unfit, $piece['sku'], $piece['label'], UnfitBox::REASON_OVERFLOW);

                continue;
            }
            [$fx, $fy, $rotated] = $footprint;

            // ¿Entra a lo largo en la fila actual? Si no, abro una fila nueva a lo ancho.
            if ($cursorX + $fx > $cargoLengthCm + self::EPSILON) {
                $rowY += $rowDepth;
                $rowDepth = 0.0;
                $cursorX = 0.0;
            }

            // ¿Entra a lo ancho la capa actual? Si no, abro una capa nueva en alto.
            if ($rowY + $fy > $cargoWidthCm + self::EPSILON) {
                $layerZ += $layerHeight;
                $layerHeight = 0.0;
                $rowY = 0.0;
                $rowDepth = 0.0;
                $cursorX = 0.0;
            }

            // ¿Queda alto para la nueva capa? Si no, ya no entra (overflow).
            if ($layerZ + $h > $cargoHeightCm + self::EPSILON) {
                $this->addUnfit($unfit, $piece['sku'], $piece['label'], UnfitBox::REASON_OVERFLOW);

                continue;
            }

            $order++;
            $placements[] = new PackedBox(
                x: $cursorX,
                y: $rowY,
                z: $layerZ,
                l: $fx,
                w: $fy,
                h: $h,
                sku: $piece['sku'],
                label: $piece['label'],
                rotated: $rotated,
                loadOrder: $order,
            );
            $placedVolumeCm3 += $fx * $fy * $h;

            $cursorX += $fx;
            $rowDepth = max($rowDepth, $fy);
            $layerHeight = max($layerHeight, $h);
        }

        $cargoVolumeCm3 = $cargoLengthCm * $cargoWidthCm * $cargoHeightCm;
        $utilization = $cargoVolumeCm3 > 0.0 ? max(0.0, min(1.0, $placedVolumeCm3 / $cargoVolumeCm3)) : 0.0;

        return new TruckLoadPlan($placements, array_values(array_map(
            static fn (array $g): UnfitBox => new UnfitBox($g['sku'], $g['label'], $g['quantity'], $g['reason']),
            $unfit,
        )), $usedKg, $usedM3, $utilization);
    }

    /**
     * Expande cada ítem en una pieza por unidad y las ordena de forma estable para que el acomodo sea
     * determinista: primero las más pesadas, luego las de mayor volumen, luego por medidas. Las piezas sin
     * medidas (no ubicables) van al final para no entorpecer el acomodo de las que sí entran.
     *
     * @param  list<LoadItem>                                                                                                    $items
     * @return list<array{sku: string, label: string, placeable: bool, l: float, w: float, h: float, weight: float, vol: float}>
     */
    private function explode(array $items): array
    {
        /** @var list<array{sku: string, label: string, placeable: bool, l: float, w: float, h: float, weight: float, vol: float}> $pieces */
        $pieces = [];
        foreach ($items as $item) {
            $placeable = $item->hasDimensions();
            $unitWeight = ($item->weightKg ?? 0.0);
            // Peso POR UNIDAD para ordenar (weightKg del ítem es por unidad).
            for ($i = 0; $i < $item->quantity; $i++) {
                $pieces[] = [
                    'sku' => $item->sku,
                    'label' => $item->label,
                    'placeable' => $placeable,
                    'l' => (float) ($item->lengthCm ?? 0.0),
                    'w' => (float) ($item->widthCm ?? 0.0),
                    'h' => (float) ($item->heightCm ?? 0.0),
                    'weight' => $unitWeight,
                    'vol' => $item->unitVolumeCm3(),
                ];
            }
        }

        usort($pieces, static function (array $a, array $b): int {
            // Las ubicables primero; luego peso desc, volumen desc, alto desc y medidas para desempate estable.
            return [$b['placeable'] ? 1 : 0, $b['weight'], $b['vol'], $b['h'], $b['l'], $b['w'], $b['sku']]
                <=> [$a['placeable'] ? 1 : 0, $a['weight'], $a['vol'], $a['h'], $a['l'], $a['w'], $a['sku']];
        });

        return $pieces;
    }

    /**
     * Elige la huella (fx a lo largo, fy a lo ancho) de una pieza: permite rotarla 90° en el plano. Descarta
     * las orientaciones que no entran en el cajón; si ninguna entra, la pieza es infactible (null). Entre las
     * válidas prefiere, de forma determinista, la que cabe en lo que queda de la fila actual; si ninguna cabe
     * sin abrir fila, la primera válida (orientación original antes que rotada).
     *
     * @return array{0: float, 1: float, 2: bool}|null [fx, fy, rotada]
     */
    private function chooseFootprint(float $l, float $w, float $cargoLength, float $cargoWidth, float $remainingLength): ?array
    {
        /** @var list<array{0: float, 1: float, 2: bool}> $valid */
        $valid = [];
        foreach ([[$l, $w, false], [$w, $l, true]] as [$fx, $fy, $rotated]) {
            if ($fx <= $cargoLength + self::EPSILON && $fy <= $cargoWidth + self::EPSILON) {
                $valid[] = [$fx, $fy, $rotated];
            }
        }
        if ($valid === []) {
            return null;
        }

        foreach ($valid as $orientation) {
            if ($orientation[0] <= $remainingLength + self::EPSILON) {
                return $orientation;
            }
        }

        return $valid[0];
    }

    /**
     * Agrupa TODOS los ítems como no colocados por un motivo (para el caso sin medidas del cajón).
     *
     * @param  list<LoadItem> $items
     * @return list<UnfitBox>
     */
    private function groupUnfit(array $items, string $reason): array
    {
        /** @var array<string, array{sku: string, label: string, quantity: int, reason: string}> $unfit */
        $unfit = [];
        foreach ($items as $item) {
            for ($i = 0; $i < $item->quantity; $i++) {
                $this->addUnfit($unfit, $item->sku, $item->label, $reason);
            }
        }

        return array_values(array_map(
            static fn (array $g): UnfitBox => new UnfitBox($g['sku'], $g['label'], $g['quantity'], $g['reason']),
            $unfit,
        ));
    }

    /**
     * Suma una unidad no colocada al grupo (sku + etiqueta + motivo), creándolo si hace falta.
     *
     * @param array<string, array{sku: string, label: string, quantity: int, reason: string}> $unfit
     */
    private function addUnfit(array &$unfit, string $sku, string $label, string $reason): void
    {
        $key = $reason.'|'.$sku.'|'.$label;
        if (!isset($unfit[$key])) {
            $unfit[$key] = ['sku' => $sku, 'label' => $label, 'quantity' => 0, 'reason' => $reason];
        }
        $unfit[$key]['quantity']++;
    }
}
