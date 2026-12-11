<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Service;

use Logistics\Customs\Domain\Model\BondedEntry;
use Logistics\Customs\Domain\Service\ImportLandedCostCalculator;
use Logistics\Customs\Domain\ValueObject\NationalizedCosting;
use Logistics\Customs\Domain\ValueObject\TaxRate;

/**
 * Puente Application entre la config (`logistics-customs`) y el servicio de dominio PURO
 * {@see ImportLandedCostCalculator}: arma las tasas (GA/ICE/IVA, defaults + overrides por SKU) y la base
 * de prorrateo desde la configuración, y calcula el costeo nacionalizado (landed cost) de una entrada.
 *
 * Así el dominio NO lee config (se mantiene puro y extraíble a microservicio) y las TASAS quedan fuera del
 * código (DECISIÓN DE NEGOCIO del dueño, afinable por entorno o, en una ola futura, por partida NANDINA).
 */
final readonly class ImportCostingResolver
{
    /**
     * @param array<string, mixed> $config contenido de config('logistics-customs')
     */
    public function __construct(
        private ImportLandedCostCalculator $calculator,
        private array $config,
    ) {}

    public function resolve(BondedEntry $entry): NationalizedCosting
    {
        /** @var array<string, mixed> $taxes */
        $taxes = is_array($this->config['taxes'] ?? null) ? $this->config['taxes'] : [];
        $ivaRate = (float) ($taxes['iva_import_rate'] ?? 0.0);

        $defaultRate = TaxRate::of(
            (float) ($taxes['ga_default_rate'] ?? 0.0),
            (float) ($taxes['ice_default_rate'] ?? 0.0),
            $ivaRate,
        );

        $overridesConfig = is_array($taxes['rate_overrides_by_sku'] ?? null) ? $taxes['rate_overrides_by_sku'] : [];
        $ratesBySku = [];
        foreach ($overridesConfig as $sku => $rates) {
            if (!is_array($rates)) {
                continue;
            }
            $ratesBySku[strtoupper((string) $sku)] = TaxRate::of(
                (float) ($rates['ga'] ?? ($taxes['ga_default_rate'] ?? 0.0)),
                (float) ($rates['ice'] ?? ($taxes['ice_default_rate'] ?? 0.0)),
                (float) ($rates['iva'] ?? $ivaRate),
            );
        }

        /** @var array<string, mixed> $landed */
        $landed = is_array($this->config['landed_cost'] ?? null) ? $this->config['landed_cost'] : [];
        $allocationBasis = (string) ($landed['allocation_basis'] ?? ImportLandedCostCalculator::BASIS_CIF);
        $ivaBase = (string) ($taxes['iva_base'] ?? ImportLandedCostCalculator::IVA_BASE_CIF_PLUS_GA_ICE);
        $capitalizeIva = (bool) ($taxes['capitalize_iva_in_cost'] ?? false);

        return $this->calculator->calculate(
            $entry->lines(),
            $entry->charges(),
            $defaultRate,
            $ratesBySku,
            $allocationBasis,
            $ivaBase,
            $capitalizeIva,
        );
    }
}
