<?php

declare(strict_types=1);

namespace Logistics\Customs\Domain\Service;

use Logistics\Customs\Domain\Exception\CustomsException;
use Logistics\Customs\Domain\ValueObject\BondedLine;
use Logistics\Customs\Domain\ValueObject\ImportCharges;
use Logistics\Customs\Domain\ValueObject\NationalizedCosting;
use Logistics\Customs\Domain\ValueObject\NationalizedLineCost;
use Logistics\Customs\Domain\ValueObject\TaxRate;

/**
 * Servicio de dominio PURO (sin Laravel) que calcula el costo NACIONALIZADO (landed cost) por línea de una
 * importación: prorratea los gastos de cabecera (flete/seguro/despacho/almacenaje) y liquida los tributos
 * (GA/ICE/IVA) sobre la base imponible (CIF), íntegramente en centavos enteros.
 *
 * Secuencia (Bolivia):
 *   1. FOB línea = unitCostCents × quantity.
 *   2. CIF línea = FOB + flete prorrateado + seguro prorrateado (base de prorrateo: CIF-value ≈ FOB, o peso).
 *   3. GA  = round(CIF × gaRate);  ICE = round(CIF × iceRate).
 *   4. base IVA = CIF (+ GA + ICE si `ivaBase` = 'cif_plus_ga_ice'); IVA = round(baseIVA × ivaRate).
 *   5. landedTotal = CIF + GA + ICE + IVA + despacho prorrateado + almacenaje prorrateado.
 *   6. landedUnit  = round(landedTotal / quantity).
 *
 * POLÍTICA DE REDONDEO DEL PRORRATEO: método del mayor resto. Cada cuota = floor(total × base_i / Σbase);
 * los centavos sobrantes se reparten de a uno a las líneas de MAYOR base (primero mayor residuo fraccional,
 * desempate por mayor base). Así la suma de las cuotas es EXACTAMENTE el total y el resto cae en la(s)
 * línea(s) de mayor valor (como pide el brief). Si Σbase = 0, el total va íntegro a la primera línea.
 *
 * Las TASAS y la base vienen de afuera (Application lee `config/logistics-customs.php`): el dominio no sabe
 * de dónde salen. Retrocompatible: sin gastos y con tasas 0, el landed unit = unitCostCents (igual que antes).
 */
final readonly class ImportLandedCostCalculator
{
    public const BASIS_CIF = 'cif';

    public const BASIS_WEIGHT = 'weight';

    public const IVA_BASE_CIF = 'cif';

    public const IVA_BASE_CIF_PLUS_GA_ICE = 'cif_plus_ga_ice';

    /**
     * @param list<BondedLine>       $lines           líneas de la entrada (no vacías)
     * @param array<string, TaxRate> $ratesBySku      overrides de tasa por SKU; lo que falte usa $defaultRate
     * @param string                 $allocationBasis self::BASIS_CIF | self::BASIS_WEIGHT
     * @param string                 $ivaBase         self::IVA_BASE_CIF | self::IVA_BASE_CIF_PLUS_GA_ICE
     * @param bool                   $capitalizeIva   ¿el IVA importación se CAPITALIZA al costo del stock?
     *                                                En Bolivia el IVA importación suele ser CRÉDITO FISCAL recuperable → NO se capitaliza
     *                                                (default false): se LIQUIDA y viaja a SAP, pero NO infla el costo del inventario. GA e ICE
     *                                                sí se capitalizan (no recuperables). DECISIÓN DE NEGOCIO: confirmar con el dueño.
     */
    public function calculate(
        array $lines,
        ImportCharges $charges,
        TaxRate $defaultRate,
        array $ratesBySku = [],
        string $allocationBasis = self::BASIS_CIF,
        string $ivaBase = self::IVA_BASE_CIF_PLUS_GA_ICE,
        bool $capitalizeIva = false,
    ): NationalizedCosting {
        if ($lines === []) {
            throw CustomsException::because('No se puede costear una importación sin líneas.');
        }

        $count = count($lines);

        // Base de prorrateo por línea. Para flete/seguro se reparte según la base elegida; para despacho/
        // almacenaje se usa el CIF ya formado. La base de flete/seguro usa FOB (proxy del valor CIF antes de
        // sumarlos) o el peso declarado.
        $valueBasis = array_map(static fn (BondedLine $l): int => $l->fobCents(), $lines);
        $weightBasis = array_map(static fn (BondedLine $l): int => $l->weightGrams ?? 0, $lines);

        $cifAllocationBasis = $allocationBasis === self::BASIS_WEIGHT && array_sum($weightBasis) > 0
            ? $weightBasis
            : $valueBasis;

        $freightShares = $this->allocate($charges->freightCents, $cifAllocationBasis);
        $insuranceShares = $this->allocate($charges->insuranceCents, $cifAllocationBasis);

        // CIF por línea = FOB + flete + seguro prorrateados.
        $cif = [];
        for ($i = 0; $i < $count; $i++) {
            $cif[$i] = $lines[$i]->fobCents() + $freightShares[$i] + $insuranceShares[$i];
        }

        // Despacho y almacenaje se prorratean por CIF (o por peso si así se configuró y hay pesos).
        $nonCifBasis = $allocationBasis === self::BASIS_WEIGHT && array_sum($weightBasis) > 0
            ? $weightBasis
            : $cif;
        $clearanceShares = $this->allocate($charges->clearanceCents, $nonCifBasis);
        $storageShares = $this->allocate($charges->storageCents, $nonCifBasis);

        $result = [];
        for ($i = 0; $i < $count; $i++) {
            $line = $lines[$i];
            $rate = $ratesBySku[$line->sku] ?? $defaultRate;

            $cifCents = $cif[$i];
            $ga = $this->applyRate($cifCents, $rate->ga);
            $ice = $this->applyRate($cifCents, $rate->ice);
            $ivaBaseCents = $ivaBase === self::IVA_BASE_CIF_PLUS_GA_ICE ? $cifCents + $ga + $ice : $cifCents;
            $iva = $this->applyRate($ivaBaseCents, $rate->iva);

            // El IVA se LIQUIDA siempre (viaja a SAP en el desglose); se CAPITALIZA al costo solo si la
            // config lo pide (en Bolivia es crédito fiscal recuperable → por defecto NO infla el costo).
            $ivaInCost = $capitalizeIva ? $iva : 0;
            $landedTotal = $cifCents + $ga + $ice + $ivaInCost + $clearanceShares[$i] + $storageShares[$i];
            // Costo por unidad (el total de la línea es la fuente de verdad; el redondeo a la unidad puede
            // diferir en centavos del total ÷ cantidad, inevitable al vender el costo por unidad a inventory).
            $landedUnit = (int) round($landedTotal / $line->quantity);

            $result[] = new NationalizedLineCost(
                sku: $line->sku,
                quantity: $line->quantity,
                fobCents: $line->fobCents(),
                freightCents: $freightShares[$i],
                insuranceCents: $insuranceShares[$i],
                cifCents: $cifCents,
                gaCents: $ga,
                iceCents: $ice,
                ivaCents: $iva,
                clearanceCents: $clearanceShares[$i],
                storageCents: $storageShares[$i],
                landedTotalCents: $landedTotal,
                landedUnitCents: $landedUnit,
            );
        }

        return NationalizedCosting::fromLines($result);
    }

    /**
     * Redondea un tributo ad-valorem a centavos (medio hacia arriba).
     */
    private function applyRate(int $baseCents, float $rate): int
    {
        if ($rate <= 0.0 || $baseCents <= 0) {
            return 0;
        }

        return (int) round($baseCents * $rate);
    }

    /**
     * Reparte `$total` centavos entre las líneas según `$basis`, con el método del mayor resto (la suma de
     * las cuotas es EXACTAMENTE `$total`). El sobrante cae en las líneas de mayor base.
     *
     * @param  array<int, int> $basis
     * @return list<int>
     */
    private function allocate(int $total, array $basis): array
    {
        // Normaliza a lista 0-indexada: las bases llegan de bucles por índice, pero PHPStan no puede probar
        // que sean `list`, y el reparto se direcciona por posición.
        $basis = array_values($basis);
        $count = count($basis);
        $shares = array_fill(0, $count, 0);
        if ($total <= 0 || $count === 0) {
            return array_values($shares);
        }

        $sum = array_sum($basis);
        if ($sum <= 0) {
            // Sin base para prorratear: cada centavo va a la primera línea (evita perder centavos).
            $shares[0] = $total;

            return array_values($shares);
        }

        $remainders = [];
        $allocated = 0;
        for ($i = 0; $i < $count; $i++) {
            $exact = $total * $basis[$i];
            $floor = intdiv($exact, $sum);
            $shares[$i] = $floor;
            $allocated += $floor;
            $remainders[$i] = $exact % $sum;
        }

        $leftover = $total - $allocated;
        if ($leftover > 0) {
            // Ordena los índices por mayor residuo fraccional; desempata por mayor base.
            $order = range(0, $count - 1);
            usort($order, static function (int $a, int $b) use ($remainders, $basis): int {
                return $remainders[$b] <=> $remainders[$a]
                    ?: $basis[$b] <=> $basis[$a]
                    ?: $a <=> $b;
            });
            for ($k = 0; $k < $leftover; $k++) {
                $shares[$order[$k % $count]]++;
            }
        }

        return array_values($shares);
    }
}
