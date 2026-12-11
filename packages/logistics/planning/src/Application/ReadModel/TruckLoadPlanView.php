<?php

declare(strict_types=1);

namespace Logistics\Planning\Application\ReadModel;

use Logistics\Planning\Domain\Packing\StowageMetrics;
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
 *
 * Además del empaque lleva los indicadores de la estiba (TR-008): centro de gravedad y reparto por eje
 * (StowageMetrics), y la cobertura por destino (TR-004): cuántas unidades de cada parada se cargaron y si
 * el destino sale completo.
 */
final readonly class TruckLoadPlanView
{
    /**
     * @param list<PackedBox>                                                                    $placements
     * @param list<UnfitBox>                                                                     $unplaced
     * @param list<array{sequence: int, label: string, total: int, placed: int, complete: bool}> $destinations
     */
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
        public array $placements,
        public array $unplaced,
        public StowageMetrics $metrics,
        public array $destinations,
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
            metrics: StowageMetrics::fromPlacements($plan->placements, $data->cargoLengthCm, $data->cargoWidthCm, $data->cargoHeightCm),
            destinations: self::buildDestinations($data, $plan),
        );
    }

    /** ¿Hay algún destino (parada) que NO sale completo (le quedaron bultos sin cargar)? */
    public function hasIncompleteDestination(): bool
    {
        foreach ($this->destinations as $destination) {
            if (!$destination['complete']) {
                return true;
            }
        }

        return false;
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
                'weight_kg' => round($box->weightKg, 3),
                // Parada de entrega (1-based) a la que pertenece; null si no está planificada.
                'stop' => $box->stopSequence,
                'destination' => $box->destinationLabel,
                'fragile' => $box->fragile,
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
            // Indicadores de la estiba (TR-008): centro de gravedad y reparto por eje.
            'metrics' => [
                'cg_x_cm' => $this->metrics->cgXCm,
                'cg_y_cm' => $this->metrics->cgYCm,
                'cg_z_cm' => $this->metrics->cgZCm,
                'cg_length_fraction' => $this->metrics->cgLengthFraction,
                'cg_width_fraction' => $this->metrics->cgWidthFraction,
                'cg_height_fraction' => $this->metrics->cgHeightFraction,
                'front_axle_share' => $this->metrics->frontAxleShare,
                'rear_axle_share' => $this->metrics->rearAxleShare,
            ],
            // Cobertura por destino (TR-004): unidades por parada y si sale completa.
            'destinations' => $this->destinations,
            // Datos estructurados para que la Presentation arme las sugerencias traducibles.
            'facts' => [
                'plan_exists' => $this->planExists,
                'fits_all' => $this->fitsAll,
                'placed_count' => $this->placedCount,
                'overflow_units' => $this->overflowUnits,
                'no_dimension_units' => $this->noDimensionUnits,
                'has_cargo_dimensions' => $this->cargoLengthCm !== null && $this->cargoWidthCm !== null && $this->cargoHeightCm !== null,
                'incomplete_destinations' => $this->incompleteDestinationCount(),
            ],
        ];
    }

    /** Cantidad de destinos (paradas) que no salen completos. */
    private function incompleteDestinationCount(): int
    {
        $count = 0;
        foreach ($this->destinations as $destination) {
            if (!$destination['complete']) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Cobertura por destino: agrupa las UNIDADES pedidas (de los ítems del plan) y las CARGADAS (de las
     * cajas colocadas) por parada de entrega; un destino sale completo si se cargaron todas sus unidades.
     * Solo cuenta ítems con parada (secuencia no nula): lo no planificado no es un destino a validar.
     *
     * @return list<array{sequence: int, label: string, total: int, placed: int, complete: bool}>
     */
    private static function buildDestinations(TruckLoadData $data, TruckLoadPlan $plan): array
    {
        /** @var array<int, array{sequence: int, label: string, total: int, placed: int}> $bySeq */
        $bySeq = [];

        foreach ($data->items as $item) {
            $seq = $item->stopSequence;
            if ($seq === null) {
                continue;
            }
            if (!isset($bySeq[$seq])) {
                $bySeq[$seq] = ['sequence' => $seq, 'label' => $item->destinationLabel, 'total' => 0, 'placed' => 0];
            }
            $bySeq[$seq]['total'] += $item->quantity;
            if ($bySeq[$seq]['label'] === '' && $item->destinationLabel !== '') {
                $bySeq[$seq]['label'] = $item->destinationLabel;
            }
        }

        foreach ($plan->placements as $box) {
            $seq = $box->stopSequence;
            if ($seq === null || !isset($bySeq[$seq])) {
                continue;
            }
            $bySeq[$seq]['placed']++;
        }

        ksort($bySeq);

        return array_values(array_map(
            static fn (array $d): array => [
                'sequence' => $d['sequence'],
                'label' => $d['label'],
                'total' => $d['total'],
                'placed' => $d['placed'],
                'complete' => $d['placed'] >= $d['total'],
            ],
            $bySeq,
        ));
    }
}
