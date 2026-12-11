<?php

declare(strict_types=1);

namespace Logistics\Customs\Domain\ValueObject;

use Logistics\Customs\Domain\Exception\CustomsException;

/**
 * Tasas de tributos de importación aplicables a una línea (fracción decimal: 0.1494 = 14.94%).
 *
 * Value object inmutable y PURO (sin Laravel): la Application las arma desde la config
 * (`logistics-customs.taxes`) y las pasa al servicio de dominio que liquida los tributos. Así el dominio
 * NO conoce de dónde salen las tasas (config, settings o partida NANDINA) y las tasas quedan fuera del código.
 *
 * - `ga`:  Gravamen Arancelario (ad-valorem sobre el CIF).
 * - `ice`: Impuesto a los Consumos Específicos ad-valorem (sobre el CIF). El ICE específico por unidad
 *          NO se modela aquí (DECISIÓN DE NEGOCIO pendiente con el dueño).
 * - `iva`: IVA importación (sobre la base configurada: CIF o CIF+GA+ICE).
 */
final readonly class TaxRate
{
    private function __construct(
        public float $ga,
        public float $ice,
        public float $iva,
    ) {}

    public static function of(float $ga, float $ice, float $iva): self
    {
        foreach (['GA' => $ga, 'ICE' => $ice, 'IVA' => $iva] as $name => $rate) {
            if ($rate < 0.0 || $rate > 1.0) {
                throw CustomsException::because("La tasa de {$name} debe estar entre 0 y 1 (fracción decimal).");
            }
        }

        return new self($ga, $ice, $iva);
    }
}
