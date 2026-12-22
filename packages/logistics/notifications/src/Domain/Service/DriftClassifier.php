<?php

declare(strict_types=1);

namespace Logistics\Notifications\Domain\Service;

/**
 * Clasifica una divergencia de stock (drift) como ACCIONABLE (requiere revisión humana) o informativa
 * (ruido tolerable), según dos umbrales configurables (B4):
 *
 * - mínimo de SKUs divergentes (`minDiscrepancies`): por debajo, se considera ruido.
 * - proporción mínima divergentes/revisados (`minRatio`, 0..1): filtra drifts grandes en absoluto pero
 *   despreciables en proporción al barrido (p. ej. 2 de 50.000).
 *
 * Es ACCIONABLE si supera AMBOS umbrales. Con los defaults (min 1, ratio 0.0) toda divergencia es
 * accionable (comportamiento histórico); el operador sube los umbrales para bajar el ruido sin perder
 * la observabilidad (el panel ve igual todos los drifts; solo cambia qué dispara alerta).
 *
 * Dominio puro: los umbrales se inyectan (los aporta la configuración en Infrastructure), nunca se leen
 * acá con helpers globales.
 */
final readonly class DriftClassifier
{
    public function __construct(
        private int $minDiscrepancies,
        private float $minRatio,
    ) {}

    public function isActionable(int $discrepancies, int $checkedSkus): bool
    {
        if ($discrepancies <= 0) {
            return false;
        }

        if ($discrepancies < max(1, $this->minDiscrepancies)) {
            return false;
        }

        return $this->ratio($discrepancies, $checkedSkus) >= $this->minRatio;
    }

    /**
     * Proporción divergentes/revisados, acotada a [0,1]. Si no se revisó ningún SKU pero hay divergencias,
     * la proporción es 1.0 (no se puede relativizar: se trata como máxima).
     */
    public function ratio(int $discrepancies, int $checkedSkus): float
    {
        if ($discrepancies <= 0) {
            return 0.0;
        }

        if ($checkedSkus <= 0) {
            return 1.0;
        }

        return (float) min(1.0, $discrepancies / $checkedSkus);
    }
}
