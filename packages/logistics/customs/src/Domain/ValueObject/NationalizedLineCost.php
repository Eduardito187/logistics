<?php

declare(strict_types=1);

namespace Logistics\Customs\Domain\ValueObject;

use Logistics\Customs\Domain\Service\ImportLandedCostCalculator;

/**
 * Costo NACIONALIZADO (landed cost) de UNA línea de la importación, desglosado, en centavos (enteros).
 * Es el RESULTADO del servicio de dominio {@see ImportLandedCostCalculator}:
 * el "CIF por ítem" + tributos + prorrateo de despacho/almacenaje.
 *
 *   CIF         = FOB + flete prorrateado + seguro prorrateado
 *   base IVA    = CIF + GA + ICE   (según config; Bolivia)
 *   landedTotal = CIF + GA + ICE + IVA + despacho prorrateado + almacenaje prorrateado
 *   landedUnit  = landedTotal / cantidad   (redondeo; el total de la línea es la fuente de verdad)
 *
 * Value object inmutable y PURO. `landedUnitCents` es lo que viaja como `unit_cost_cents` del evento PIN
 * a inventory (contrato EXACTO); el resto del desglose viaja como enriquecimiento para SAP.
 */
final readonly class NationalizedLineCost
{
    public function __construct(
        public string $sku,
        public int $quantity,
        public int $fobCents,
        public int $freightCents,
        public int $insuranceCents,
        public int $cifCents,
        public int $gaCents,
        public int $iceCents,
        public int $ivaCents,
        public int $clearanceCents,
        public int $storageCents,
        public int $landedTotalCents,
        public int $landedUnitCents,
    ) {}

    /**
     * Forma primitiva para enriquecer el payload del evento (SAP). Las claves EXACTAS del contrato con
     * inventory (`sku`, `accepted`, `unit_cost_cents`, `expires_at`) las arma el agregado; esto es el extra.
     *
     * @return array{sku: string, quantity: int, fob_cents: int, freight_cents: int, insurance_cents: int, cif_cents: int, ga_cents: int, ice_cents: int, iva_cents: int, clearance_cents: int, storage_cents: int, landed_total_cents: int, landed_unit_cost_cents: int}
     */
    public function toArray(): array
    {
        return [
            'sku' => $this->sku,
            'quantity' => $this->quantity,
            'fob_cents' => $this->fobCents,
            'freight_cents' => $this->freightCents,
            'insurance_cents' => $this->insuranceCents,
            'cif_cents' => $this->cifCents,
            'ga_cents' => $this->gaCents,
            'ice_cents' => $this->iceCents,
            'iva_cents' => $this->ivaCents,
            'clearance_cents' => $this->clearanceCents,
            'storage_cents' => $this->storageCents,
            'landed_total_cents' => $this->landedTotalCents,
            'landed_unit_cost_cents' => $this->landedUnitCents,
        ];
    }
}
