<?php

declare(strict_types=1);

namespace Logistics\Customs\Presentation\Filament\Support;

/**
 * Estimación de landed cost para la VISTA del admin, derivada SOLO de los campos actuales de la entrada en
 * depósito (líneas + gastos de cabecera). NO es el costeo oficial de nacionalización (ese lo calcula el
 * dominio, `ImportLandedCostCalculator`, con prorrateo por línea y, más adelante, tributos GA/IVA/ICE): es
 * una estimación de tablero para priorizar y dar contexto a la decisión.
 *
 * landed cost estimado = FOB (Σ costo_unitario × cantidad de cada línea) + flete + seguro + despacho +
 * almacenaje. Íntegramente en centavos (int), nunca float. Cuando el dominio enriquezca los tributos, este cálculo
 * se reemplaza por el costeo real sin tocar la vista.
 */
final class ImportCostEstimate
{
    /**
     * Valor FOB de la entrada (base comercial), en centavos: suma de costo_unitario × cantidad por línea.
     *
     * @param list<array{sku?: string, quantity?: int|string, unit_cost_cents?: int|string}>|mixed $lines
     */
    public static function fobCents(mixed $lines): int
    {
        if (!is_array($lines)) {
            return 0;
        }

        $total = 0;
        foreach ($lines as $line) {
            if (!is_array($line)) {
                continue;
            }
            $quantity = (int) ($line['quantity'] ?? 0);
            $unitCost = (int) ($line['unit_cost_cents'] ?? 0);
            $total += $quantity * $unitCost;
        }

        return $total;
    }

    /**
     * Gastos de cabecera (flete + seguro + despacho + almacenaje) en centavos.
     */
    public static function chargesCents(int $freight, int $insurance, int $clearance, int $storage): int
    {
        return max(0, $freight) + max(0, $insurance) + max(0, $clearance) + max(0, $storage);
    }

    /**
     * Landed cost estimado (FOB + gastos de cabecera) en centavos.
     *
     * @param list<array{sku?: string, quantity?: int|string, unit_cost_cents?: int|string}>|mixed $lines
     */
    public static function landedCents(mixed $lines, int $freight, int $insurance, int $clearance, int $storage): int
    {
        return self::fobCents($lines) + self::chargesCents($freight, $insurance, $clearance, $storage);
    }

    /**
     * Formatea centavos como importe con 2 decimales y la moneda (p. ej. "1,234.56 BOB").
     */
    public static function money(int $cents, string $currency): string
    {
        return number_format($cents / 100, 2).' '.$currency;
    }
}
