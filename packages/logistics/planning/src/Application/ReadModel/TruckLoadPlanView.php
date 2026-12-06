<?php

declare(strict_types=1);

namespace Logistics\Planning\Application\ReadModel;

use Logistics\Planning\Domain\ValueObject\PackedBox;
use Logistics\Planning\Domain\ValueObject\TruckLoadPlan;
use Logistics\Planning\Domain\ValueObject\UnfitBox;

/**
 * Modelo de lectura de la página "Truck 3D load": forma plana en primitivos del cajón del camión y de las
 * cajas ya ubicadas, lista para el visor Three.js y el panel de sugerencias.
 *
 * Unidades: las medidas del cajón del vehículo van en CENTÍMETROS (cargo_*_cm, como las guarda la flota);
 * las coordenadas y medidas de cada caja van en METROS (el visor 3D trabaja en metros). La Presentation
 * compone las frases de sugerencia (en inglés, traducibles) a partir de los datos estructurados de aquí.
 */
final readonly class TruckLoadPlanView
{
    private function __construct(
        public string $plate,
        public ?float $cargoLengthCm,
        public ?float $cargoWidthCm,
        public ?float $cargoHeightCm,
        public float $capacityKg,
        public float $capacityM3,
        public float $usedKg,
        public float $usedM3,
        public float $volumePct,
        public float $weightPct,
        public ?float $geometricUtilization,
        public bool $planExists,
        public bool $fitsAll,
        public int $placedCount,
        public int $overflowUnits,
        public int $noDimensionUnits,
        /** @var list<PackedBox> */
        public array $placements,
        /** @var list<UnfitBox> */
        public array $unplaced,
    ) {}

    public static function from(TruckLoadData $data, TruckLoadPlan $plan): self
    {
        $volumePct = $data->capacityM3 > 0.0 ? $plan->usedM3 / $data->capacityM3 : 0.0;
        $weightPct = $data->capacityKg > 0.0 ? $plan->usedKg / $data->capacityKg : 0.0;

        return new self(
            plate: $data->plate,
            cargoLengthCm: $data->cargoLengthCm,
            cargoWidthCm: $data->cargoWidthCm,
            cargoHeightCm: $data->cargoHeightCm,
            capacityKg: $data->capacityKg,
            capacityM3: $data->capacityM3,
            usedKg: round($plan->usedKg, 2),
            usedM3: round($plan->usedM3, 3),
            volumePct: round($volumePct, 4),
            weightPct: round($weightPct, 4),
            geometricUtilization: $plan->volumeUtilization === null ? null : round($plan->volumeUtilization, 4),
            planExists: $data->planExists,
            fitsAll: $plan->fitsAll(),
            placedCount: count($plan->placements),
            overflowUnits: $plan->unplacedUnitsByReason(UnfitBox::REASON_OVERFLOW),
            noDimensionUnits: $plan->unplacedUnitsByReason(UnfitBox::REASON_NO_DIMENSIONS),
            placements: $plan->placements,
            unplaced: $plan->unplaced,
        );
    }

    /**
     * Forma primitiva para el visor 3D. Las cajas en METROS (÷100 desde cm); el cajón en cm (lo convierte
     * el visor). No incluye `suggestions`: esas frases las compone la Presentation con __() para traducirlas.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'vehicle' => [
                'plate' => $this->plate,
                'cargo_l_cm' => $this->cargoLengthCm,
                'cargo_w_cm' => $this->cargoWidthCm,
                'cargo_h_cm' => $this->cargoHeightCm,
                'capacity_kg' => $this->capacityKg,
                'capacity_m3' => $this->capacityM3,
            ],
            'boxes' => array_map(static fn (PackedBox $box): array => [
                // cm → m para el visor; la esquina mínima y las medidas de colocación.
                'x' => round($box->x / 100.0, 4),
                'y' => round($box->y / 100.0, 4),
                'z' => round($box->z / 100.0, 4),
                'l' => round($box->l / 100.0, 4),
                'w' => round($box->w / 100.0, 4),
                'h' => round($box->h / 100.0, 4),
                'sku' => $box->sku,
                'label' => $box->label,
                'rotated' => $box->rotated,
                'order' => $box->loadOrder,
            ], $this->placements),
            'unplaced' => array_map(static fn (UnfitBox $box): array => [
                'sku' => $box->sku,
                'label' => $box->label,
                'qty' => $box->quantity,
                'reason' => $box->reason,
            ], $this->unplaced),
            'used_kg' => $this->usedKg,
            'used_m3' => $this->usedM3,
            'volume_pct' => $this->volumePct,
            'weight_pct' => $this->weightPct,
            'geometric_utilization' => $this->geometricUtilization,
            // Datos estructurados para que la Presentation arme las sugerencias traducibles.
            'facts' => [
                'plan_exists' => $this->planExists,
                'fits_all' => $this->fitsAll,
                'placed_count' => $this->placedCount,
                'overflow_units' => $this->overflowUnits,
                'no_dimension_units' => $this->noDimensionUnits,
                'has_cargo_dimensions' => $this->cargoLengthCm !== null && $this->cargoWidthCm !== null && $this->cargoHeightCm !== null,
            ],
        ];
    }
}
