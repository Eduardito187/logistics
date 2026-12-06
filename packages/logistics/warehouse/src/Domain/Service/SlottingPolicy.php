<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Domain\Service;

use Logistics\Warehouse\Domain\ValueObject\BinCandidate;
use Logistics\Warehouse\Domain\ValueObject\RankedBin;
use Logistics\Warehouse\Domain\ValueObject\SkuProfile;

/**
 * Política de slotting (OLA VI, F11.3): puntúa y rankea bins candidatos para ubicar una cantidad de un SKU.
 * PHP puro y DETERMINISTA (mismas entradas → mismo orden); no consulta nada, solo lee los VO que recibe.
 *
 * Reglas (por peso, mayor score = mejor):
 *   (a) SKU caliente o clase A → prefiere el bin más CERCA de la salida (si hay distancia conocida).
 *   (b) el bin debe tener capacidad suficiente (peso Y volumen) para la cantidad, cuando ambos se conocen;
 *       un bin que no alcanza se descarta (no es una sugerencia válida).
 *   (c) prefiere bins que YA contienen el mismo SKU (consolidación).
 *   (d) penaliza la sobre-ocupación (dejar el bin muy ajustado).
 */
final class SlottingPolicy
{
    /** Premio por consolidar (juntar el mismo SKU): domina sobre la cercanía. */
    private const float CONSOLIDATION_REWARD = 1000.0;

    /** Techo del premio por cercanía a la salida; a mayor distancia, menor premio (nunca negativo). */
    private const float PROXIMITY_MAX = 1000.0;

    /** Castigo máximo por ajustar el bin al límite de su capacidad (sobre-ocupación). */
    private const float OVERFILL_PENALTY = 200.0;

    /** Desempate por cercanía para SKUs no rápidos: pequeño, solo ordena empates. */
    private const float DISTANCE_TIEBREAK = 0.001;

    /**
     * Rankea los candidatos para ubicar `quantity` unidades del SKU descrito por `profile`.
     *
     * @param  list<BinCandidate> $candidates
     * @return list<RankedBin>    rankeados de mejor a peor (score desc, desempate por código asc)
     */
    public function rank(SkuProfile $profile, int $quantity, array $candidates): array
    {
        $requiredWeight = $this->required($profile->unitWeightKg, $quantity);
        $requiredVolume = $this->required($profile->unitVolumeM3, $quantity);

        $ranked = [];
        foreach ($candidates as $candidate) {
            // Regla (b): descartar el bin que no alcanza en peso o en volumen (ambos lados conocidos).
            if ($this->exceeds($requiredWeight, $candidate->remainingWeightKg)
                || $this->exceeds($requiredVolume, $candidate->remainingVolumeM3)) {
                continue;
            }

            $ranked[] = $this->score($profile, $candidate, $requiredVolume);
        }

        usort($ranked, static function (RankedBin $a, RankedBin $b): int {
            // Mejor score primero; empate: código ascendente (determinista).
            return $b->score <=> $a->score ?: strcmp($a->code, $b->code);
        });

        return $ranked;
    }

    /**
     * Puntúa un candidato factible y arma su razón legible (en inglés).
     */
    private function score(SkuProfile $profile, BinCandidate $candidate, ?float $requiredVolume): RankedBin
    {
        $score = 0.0;
        $reasons = [];

        // Regla (a): cercanía a la salida para SKUs rápidos (caliente o clase A).
        if ($candidate->distanceToExit !== null) {
            if ($profile->isFastMoving()) {
                $score += max(0.0, self::PROXIMITY_MAX - $candidate->distanceToExit);
                $reasons[] = 'closest to dispatch';
            } else {
                // SKU normal: la distancia solo desempata, no domina el ranking.
                $score += max(0.0, self::PROXIMITY_MAX - $candidate->distanceToExit) * self::DISTANCE_TIEBREAK;
            }
        }

        // Regla (c): consolidación del mismo SKU.
        if ($candidate->alreadyStocksSku) {
            $score += self::CONSOLIDATION_REWARD;
            $reasons[] = 'already stocks this SKU';
        }

        // Regla (d): penalizar la sobre-ocupación (cuanto más del hueco se consume, más castigo).
        if ($requiredVolume !== null && $candidate->remainingVolumeM3 !== null && $candidate->remainingVolumeM3 > 0.0) {
            $usedFraction = min(1.0, $requiredVolume / $candidate->remainingVolumeM3);
            $score -= $usedFraction * self::OVERFILL_PENALTY;
            $reasons[] = 'fits available capacity';
        }

        if ($reasons === []) {
            $reasons[] = 'available bin';
        }

        return new RankedBin(
            $candidate->locationId,
            $candidate->code,
            $candidate->pathLabel,
            round($score, 4),
            ucfirst(implode('; ', $reasons)),
        );
    }

    /**
     * Requerimiento total (unidad × cantidad) si la medida unitaria se conoce y la cantidad es positiva.
     */
    private function required(?float $unit, int $quantity): ?float
    {
        if ($unit === null || $quantity <= 0) {
            return null;
        }

        return $unit * $quantity;
    }

    /**
     * ¿El requerimiento supera la capacidad restante? Solo cuando AMBOS se conocen (si no, no bloquea).
     */
    private function exceeds(?float $required, ?float $remaining): bool
    {
        return $required !== null && $remaining !== null && $required > $remaining;
    }
}
