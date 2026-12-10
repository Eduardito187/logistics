<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Service;

/**
 * Clasificador de rotación de ubicaciones por VELOCIDAD DE SALIDA (heatmap del gemelo 3D, frente A2).
 *
 * Criterio (documentado): se rankean las ubicaciones por las unidades que SALIERON en la ventana de
 * observación (la suma, en valor absoluto, de los deltas negativos del ledger), de mayor a menor. El corte
 * por clases es:
 *   - A = 20% superior del movimiento (los bins más "calientes", de rotación alta),
 *   - B = el siguiente 30%,
 *   - C = el resto (rotación baja).
 * Una ubicación SIN salidas en la ventana no recibe clase (queda fuera del mapa → el lector la expone como
 * null). A igualdad de salidas, el orden se desempata por id de ubicación para ser determinista.
 *
 * Dominio puro: sin Laravel, sin acceso a datos. Recibe el agregado ya calculado y solo aplica la política.
 */
final class RotationClassifier
{
    /** Porción superior (por movimiento) que se clasifica como A. */
    private const float CLASS_A_SHARE = 0.20;

    /** Porción siguiente (por movimiento) que se clasifica como B; el resto es C. */
    private const float CLASS_B_SHARE = 0.30;

    /**
     * @param  array<string, int>    $outByLocation unidades que salieron (>0) por id de ubicación en la ventana
     * @return array<string, string> id de ubicación → clase 'A' | 'B' | 'C' (solo las que tuvieron salidas)
     */
    public static function classify(array $outByLocation): array
    {
        // Solo participan del ranking las ubicaciones con salidas reales (> 0).
        $ranked = [];
        foreach ($outByLocation as $locationId => $out) {
            if ($out > 0) {
                $ranked[] = ['id' => $locationId, 'out' => $out];
            }
        }

        if ($ranked === []) {
            return [];
        }

        // Orden descendente por salidas; a igualdad, ascendente por id (determinista).
        usort(
            $ranked,
            static fn (array $x, array $y): int => [$y['out'], $x['id']] <=> [$x['out'], $y['id']],
        );

        $total = count($ranked);
        $aCount = (int) ceil($total * self::CLASS_A_SHARE);
        $bCount = (int) ceil($total * self::CLASS_B_SHARE);

        $result = [];
        foreach ($ranked as $index => $entry) {
            if ($index < $aCount) {
                $class = 'A';
            } elseif ($index < $aCount + $bCount) {
                $class = 'B';
            } else {
                $class = 'C';
            }
            $result[$entry['id']] = $class;
        }

        return $result;
    }
}
