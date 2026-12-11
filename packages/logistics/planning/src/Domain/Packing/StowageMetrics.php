<?php

declare(strict_types=1);

namespace Logistics\Planning\Domain\Packing;

use Logistics\Planning\Domain\ValueObject\PackedBox;

/**
 * Métricas físicas de la estiba (TR-002 / TR-008): centro de gravedad y reparto de peso entre el eje
 * delantero (cabina, x = 0) y el trasero (puerta, x = largo del cajón).
 *
 * El centro de gravedad se pondera por el PESO de cada caja; si no hay pesos (todas en 0) se cae a una
 * ponderación por volumen, para que el indicador siga siendo útil cuando el catálogo no trae peso. Las
 * fracciones longitudinal/transversal/vertical están normalizadas 0..1 respecto a la medida del cajón
 * (0 = fondo/izquierda/piso, 1 = puerta/derecha/techo); 0.5 es el centro ideal.
 *
 * El reparto por eje es una ESTIMACIÓN simple de palanca: con los ejes en x = 0 y x = largo, la fracción
 * sobre el eje trasero es cgX/largo y sobre el delantero 1 - cgX/largo. Sirve para avisar de un camión
 * descompensado, no para un cálculo legal de pesos por eje. Dato puro, inmutable.
 */
final readonly class StowageMetrics
{
    private function __construct(
        public bool $hasCargo,
        /** Centro de gravedad en cm (ejes del cajón); null si no hay cajas o cajón. */
        public ?float $cgXCm,
        public ?float $cgYCm,
        public ?float $cgZCm,
        /** Fracciones 0..1 del CG respecto a cada medida del cajón; null si no se pueden calcular. */
        public ?float $cgLengthFraction,
        public ?float $cgWidthFraction,
        public ?float $cgHeightFraction,
        /** Reparto estimado del peso: fracción 0..1 sobre el eje delantero y el trasero. */
        public float $frontAxleShare,
        public float $rearAxleShare,
    ) {}

    /**
     * @param list<PackedBox> $placements
     */
    public static function fromPlacements(
        array $placements,
        ?float $cargoLengthCm,
        ?float $cargoWidthCm,
        ?float $cargoHeightCm,
    ): self {
        $hasCargo = $cargoLengthCm !== null && $cargoWidthCm !== null && $cargoHeightCm !== null
            && $cargoLengthCm > 0.0 && $cargoWidthCm > 0.0 && $cargoHeightCm > 0.0;

        if ($placements === []) {
            return new self($hasCargo, null, null, null, null, null, null, 0.5, 0.5);
        }

        // Ponderar por peso; si la suma de pesos es 0, por volumen (fallback para catálogos sin peso).
        $totalWeight = 0.0;
        foreach ($placements as $box) {
            $totalWeight += $box->weightKg;
        }
        $useWeight = $totalWeight > 0.0;

        $sum = 0.0;
        $cx = 0.0;
        $cy = 0.0;
        $cz = 0.0;
        foreach ($placements as $box) {
            $weight = $useWeight ? $box->weightKg : ($box->l * $box->w * $box->h);
            $sum += $weight;
            $cx += $weight * $box->centerX();
            $cy += $weight * $box->centerY();
            $cz += $weight * $box->centerZ();
        }

        if ($sum <= 0.0) {
            return new self($hasCargo, null, null, null, null, null, null, 0.5, 0.5);
        }

        $cgX = $cx / $sum;
        $cgY = $cy / $sum;
        $cgZ = $cz / $sum;

        $lengthFraction = $hasCargo && $cargoLengthCm !== null && $cargoLengthCm > 0.0 ? $cgX / $cargoLengthCm : null;
        $widthFraction = $hasCargo && $cargoWidthCm !== null && $cargoWidthCm > 0.0 ? $cgY / $cargoWidthCm : null;
        $heightFraction = $hasCargo && $cargoHeightCm !== null && $cargoHeightCm > 0.0 ? $cgZ / $cargoHeightCm : null;

        // Reparto por eje: palanca simple sobre el largo. Sin largo del cajón se asume balanceado.
        $rear = $lengthFraction !== null ? max(0.0, min(1.0, $lengthFraction)) : 0.5;
        $front = 1.0 - $rear;

        return new self(
            $hasCargo,
            round($cgX, 2),
            round($cgY, 2),
            round($cgZ, 2),
            $lengthFraction === null ? null : round($lengthFraction, 4),
            $widthFraction === null ? null : round($widthFraction, 4),
            $heightFraction === null ? null : round($heightFraction, 4),
            round($front, 4),
            round($rear, 4),
        );
    }
}
