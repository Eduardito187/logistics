<?php

declare(strict_types=1);

namespace Logistics\Planning\Domain\Service;

use Logistics\Planning\Domain\ValueObject\PackBox;
use Logistics\Planning\Domain\ValueObject\PackResult;

/**
 * Empaque VOLUMÉTRICO geométrico (F11.5): dadas las medidas interiores del cajón de carga (L×A×H) y una
 * lista de cajas con sus medidas, decide si las cajas CABEN físicamente apilándolas, no solo si suman
 * menos kg/m3. Es el refinamiento sobre la heurística kg/m3: detecta el caso de una pieza que entra por
 * peso y volumen pero no por forma (p. ej. más larga que el cajón).
 *
 * Enfoque POR CAPAS, degradando (decisión 7 del roadmap): si falta CUALQUIER medida (del cajón o de
 * alguna caja), NO intenta geometría y devuelve un resultado 'heuristic' cuyo veredicto es el del chequeo
 * kg/m3 que le pasan. Así el comportamiento es idéntico al de hoy cuando no hay dimensiones.
 *
 * Heurística de apilado determinista (shelf/layer packing en 3 ejes): ancho W (x), profundidad D (y) y
 * alto H (z). Las cajas se ordenan de forma estable (alto desc, luego huella desc) y se colocan por
 * "estantes" que avanzan en profundidad y por "capas" que avanzan en alto; se permite rotar la huella 90°
 * en el plano horizontal (nunca de costado: la caja conserva su alto). Es conservador: nunca dice que
 * cabe algo que no cabe; a lo sumo rechaza un acomodo que un empaque óptimo sí lograría. Suficiente como
 * guarda de factibilidad. PHP puro, sin I/O, determinista.
 */
final readonly class VolumetricPacker
{
    /**
     * @param list<PackBox> $boxes                Cajas a cargar (con su cantidad)
     * @param bool          $heuristicFits        Veredicto del chequeo kg/m3 de siempre, usado si se degrada
     * @param float         $heuristicUtilization Ocupación m3 del chequeo kg/m3, usada si se degrada
     */
    public function pack(
        ?float $cargoLengthCm,
        ?float $cargoWidthCm,
        ?float $cargoHeightCm,
        array $boxes,
        bool $heuristicFits,
        float $heuristicUtilization = 0.0,
    ): PackResult {
        // Degradación: sin medidas del cajón, o con alguna caja sin medidas, no hay geometría posible.
        if ($cargoLengthCm === null || $cargoWidthCm === null || $cargoHeightCm === null) {
            return PackResult::heuristic($heuristicFits, $heuristicUtilization);
        }
        foreach ($boxes as $box) {
            if (!$box->isComplete()) {
                return PackResult::heuristic($heuristicFits, $heuristicUtilization);
            }
        }

        $pieces = $this->explode($boxes);

        $containerVolume = $cargoLengthCm * $cargoWidthCm * $cargoHeightCm;
        $boxesVolume = 0.0;
        foreach ($pieces as [$l, $w, $h]) {
            $boxesVolume += $l * $w * $h;
        }
        $utilization = $containerVolume > 0.0 ? $boxesVolume / $containerVolume : 1.0;

        // Si el volumen ya se pasó, ni vale la pena intentar acomodar.
        if ($utilization > 1.0) {
            return PackResult::volumetric(false, $utilization);
        }

        $fits = $this->fitsByLayers($cargoLengthCm, $cargoWidthCm, $cargoHeightCm, $pieces);

        return PackResult::volumetric($fits, $utilization);
    }

    /**
     * Expande cada caja en tantas piezas como su cantidad y las ordena de forma estable para que el
     * acomodo sea determinista: primero las más altas, luego las de mayor huella (largo×ancho), luego por
     * medidas, para que dos corridas con la misma entrada den el mismo veredicto.
     *
     * @param  list<PackBox>                             $boxes
     * @return list<array{0: float, 1: float, 2: float}>
     */
    private function explode(array $boxes): array
    {
        /** @var list<array{0: float, 1: float, 2: float}> $pieces */
        $pieces = [];
        foreach ($boxes as $box) {
            // isComplete() ya se verificó antes de llamar a explode(): las tres medidas no son null.
            $l = (float) $box->lengthCm;
            $w = (float) $box->widthCm;
            $h = (float) $box->heightCm;
            for ($i = 0; $i < $box->quantity; $i++) {
                $pieces[] = [$l, $w, $h];
            }
        }

        usort($pieces, static function (array $a, array $b): int {
            return [$b[2], $b[0] * $b[1], $b[0], $b[1]]
                <=> [$a[2], $a[0] * $a[1], $a[0], $a[1]];
        });

        return $pieces;
    }

    /**
     * Acomoda las piezas por estantes (avanzan en profundidad D) dentro de capas (avanzan en alto H).
     * Devuelve false en cuanto una pieza no entra ni rotándola, o cuando se acabó el alto del cajón.
     *
     * @param list<array{0: float, 1: float, 2: float}> $pieces
     */
    private function fitsByLayers(float $width, float $depth, float $height, array $pieces): bool
    {
        $cursorX = 0.0;      // ancho consumido en el estante actual
        $shelfY = 0.0;       // profundidad donde arranca el estante actual
        $shelfDepth = 0.0;   // profundidad del estante actual (la caja más profunda puesta en él)
        $layerZ = 0.0;       // alto donde arranca la capa actual
        $layerHeight = 0.0;  // alto de la capa actual (la caja más alta puesta en ella)

        foreach ($pieces as [$l, $w, $h]) {
            // El alto de la pieza es fijo (no se tumba): si no entra en el alto del cajón, es imposible.
            if ($h > $height) {
                return false;
            }

            $footprint = $this->chooseFootprint($l, $w, $width, $depth, $width - $cursorX);
            if ($footprint === null) {
                return false;
            }
            [$fx, $fy] = $footprint;

            // ¿Cabe a lo ancho en el estante actual? Si no, abro un estante nuevo en profundidad.
            if ($cursorX + $fx > $width + self::EPSILON) {
                $shelfY += $shelfDepth;
                $shelfDepth = 0.0;
                $cursorX = 0.0;
            }

            // ¿Cabe en profundidad la capa actual? Si no, abro una capa nueva en alto.
            if ($shelfY + $fy > $depth + self::EPSILON) {
                $layerZ += $layerHeight;
                $layerHeight = 0.0;
                $shelfY = 0.0;
                $shelfDepth = 0.0;
                $cursorX = 0.0;
            }

            // ¿Queda alto para la nueva capa? Si no, ya no entra.
            if ($layerZ + $h > $height + self::EPSILON) {
                return false;
            }

            $cursorX += $fx;
            $shelfDepth = max($shelfDepth, $fy);
            $layerHeight = max($layerHeight, $h);
        }

        return true;
    }

    /**
     * Elige la huella (fx a lo ancho, fy en profundidad) de una pieza: permite rotarla 90° en el plano.
     * Descarta las orientaciones que no entran en el cajón (ni a lo ancho ni en profundidad): si ninguna
     * entra, la pieza es infactible (devuelve null). Entre las válidas prefiere, de forma determinista, la
     * que cabe en lo que queda del estante actual; si ninguna cabe sin abrir estante, la primera válida.
     *
     * @return array{0: float, 1: float}|null
     */
    private function chooseFootprint(float $l, float $w, float $width, float $depth, float $remainingWidth): ?array
    {
        /** @var list<array{0: float, 1: float}> $valid */
        $valid = [];
        foreach ([[$l, $w], [$w, $l]] as [$fx, $fy]) {
            if ($fx <= $width + self::EPSILON && $fy <= $depth + self::EPSILON) {
                $valid[] = [$fx, $fy];
            }
        }
        if ($valid === []) {
            return null;
        }

        foreach ($valid as $orientation) {
            if ($orientation[0] <= $remainingWidth + self::EPSILON) {
                return $orientation;
            }
        }

        return $valid[0];
    }

    /** Tolerancia para comparar medidas en coma flotante (cm). */
    private const float EPSILON = 0.0001;
}
