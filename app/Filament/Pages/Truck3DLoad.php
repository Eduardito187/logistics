<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Concerns\TuckedUnderHub;
use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Logistics\Planning\Application\Query\GetTruckLoadPlan\GetTruckLoadPlan;
use Logistics\Planning\Application\ReadModel\TruckLoadPlanView;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Throwable;

/**
 * Página "Truck 3D load": un visor Three.js CLIENTE-SIDE en el admin Filament que muestra, en 3D, el cajón
 * de carga de un camión con los BULTOS del plan de un día YA UBICADOS dentro (cada caja en sus coordenadas
 * reales), más un panel de sugerencias (ocupación de volumen/peso, qué NO entra y el orden de carga
 * recomendado). La usa la oficina para planificar/verificar cómo cargar un camión.
 *
 * Arquitectura (igual que el gemelo 3D del almacén): TODAS las lecturas salen del lado CQRS
 * (QueryBus → GetTruckLoadPlan → TruckLoadPlanView), nunca de Eloquent ni del dominio directo; el único DB
 * directo es la lista de vehículos del selector (lectura cross-context tolerante). El empaque con
 * coordenadas lo hace el dominio puro (TruckLoadPlanner). Render 100% en el navegador con Three.js
 * SELF-HOST (CERO CDN). Nada de UUID a la vista: el camión se muestra por PLACA; cada caja por nombre + SKU.
 * Texto visible en inglés (regla 5); comentarios en español (regla 6). Grupo de navegación: Network.
 */
final class Truck3DLoad extends Page
{
    use TuckedUnderHub;
    use OfficeOnly;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-truck';

    protected string $view = 'filament.pages.truck-3d-load';

    /** Vehículo elegido (UUID interno; a la vista va su placa). Lo fija el selector por Livewire. */
    public ?string $vehicleId = null;

    /** Fecha del plan ('Y-m-d'). Por defecto, hoy. */
    public ?string $planDate = null;

    // Tucado: se alcanza desde el hub de sección WarehouseHub, no desde el menú global.
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getNavigationGroup(): string
    {
        return __('Move goods');
    }

    public static function getNavigationSort(): int
    {
        // Junto al gemelo 3D del almacén (34); el visor de carga del camión lo sigue.
        return 35;
    }

    public static function getNavigationLabel(): string
    {
        return __('Truck 3D load');
    }

    public function getTitle(): string
    {
        return __('Truck 3D load');
    }

    /**
     * Fija el vehículo por defecto (el primero del selector) y la fecha (hoy) al montar. Luego el selector
     * y el campo de fecha los cambian por Livewire.
     */
    public function mount(): void
    {
        if ($this->planDate === null || $this->planDate === '') {
            $this->planDate = date('Y-m-d');
        }
        if ($this->vehicleId === null || $this->vehicleId === '') {
            $this->vehicleId = array_key_first($this->vehicleOptions());
        }
    }

    /**
     * Opciones id→placa para el selector de vehículo (NUNCA UUID a la vista). Datos reales de la flota,
     * ordenados por placa. Tolerante: mapa vacío si la tabla no existe todavía.
     *
     * @return array<string, string>
     */
    public function vehicleOptions(): array
    {
        try {
            $rows = DB::table('fleet_vehicles')
                ->orderBy('plate')
                ->get(['id', 'plate', 'model']);
        } catch (Throwable) {
            return [];
        }

        /** @var array<string, string> $options */
        $options = [];
        foreach ($rows as $row) {
            $data = (array) $row;
            $id = isset($data['id']) && is_scalar($data['id']) ? (string) $data['id'] : '';
            if ($id === '') {
                continue;
            }
            $plate = isset($data['plate']) && is_scalar($data['plate']) ? (string) $data['plate'] : '';
            $model = isset($data['model']) && is_scalar($data['model']) ? trim((string) $data['model']) : '';
            // Etiqueta legible: placa — modelo (nunca UUID). El modelo es opcional.
            $options[$id] = $model !== '' ? $plate.' — '.$model : $plate;
        }

        return $options;
    }

    /**
     * Plan de carga 3D del camión para la fecha: lo pide por el QueryBus y le agrega las frases de
     * sugerencia (en inglés, traducibles) a partir de los datos estructurados de la vista. Lo llama el
     * navegador (`$wire.loadPlan(vehicleId, planDate)`). Tolerante: ante cualquier error devuelve un plan
     * vacío pero válido para que el visor no quede roto.
     *
     * @return array<string, mixed>
     */
    public function loadPlan(string $vehicleId, string $planDate): array
    {
        $vehicleId = trim($vehicleId);
        $planDate = trim($planDate) !== '' ? trim($planDate) : date('Y-m-d');
        if ($vehicleId === '') {
            return $this->emptyPlan($planDate);
        }

        try {
            /** @var TruckLoadPlanView|null $view */
            $view = app(QueryBus::class)->ask(new GetTruckLoadPlan($vehicleId, $planDate));
        } catch (Throwable) {
            return $this->emptyPlan($planDate);
        }

        if ($view === null) {
            return $this->emptyPlan($planDate);
        }

        $plan = $view->toArray();
        $plan['plan_date'] = $planDate;
        $plan['suggestions'] = $this->suggestions($view);

        return $plan;
    }

    /**
     * Frases de sugerencia para el panel derecho, compuestas con __() (en inglés, traducibles por es.json) a
     * partir de los datos estructurados de la vista. Orden: estado del plan → ocupación → qué no entra →
     * cómo cargar.
     *
     * @return list<string>
     */
    private function suggestions(TruckLoadPlanView $view): array
    {
        $out = [];

        $hasCargo = $view->cargoLengthCm !== null && $view->cargoWidthCm !== null && $view->cargoHeightCm !== null;
        if (!$hasCargo) {
            $out[] = __('This vehicle has no cargo box dimensions set. Add them to the vehicle to see the 3D packing.');
        }

        if (!$view->planExists) {
            $out[] = __('No plan for this vehicle on this date.');

            return $out;
        }

        if ($view->placedCount === 0 && $view->overflowUnits === 0 && $view->noDimensionUnits === 0) {
            $out[] = __('The plan has no packages with catalog data to load.');

            return $out;
        }

        $out[] = __('Volume: :pct% of the vehicle capacity.', ['pct' => $this->pct($view->volumePct)]);
        $out[] = __('Weight: :pct% of the vehicle capacity.', ['pct' => $this->pct($view->weightPct)]);

        if ($view->volumePct > 1.0) {
            $out[] = __('Over capacity: the load exceeds the vehicle volume capacity.');
        }
        if ($view->weightPct > 1.0) {
            $out[] = __('Overweight: the load exceeds the vehicle weight capacity.');
        }

        if ($view->overflowUnits > 0) {
            $out[] = __(':count package(s) do not fit in the cargo box and were left out.', ['count' => $view->overflowUnits]);
        }
        if ($view->noDimensionUnits > 0) {
            $out[] = __(':count package(s) have no dimensions in the catalog and could not be placed.', ['count' => $view->noDimensionUnits]);
        }

        // Cobertura por destino (TR-004): avisar si alguna parada no sale completa.
        if ($view->destinations !== []) {
            if ($view->hasIncompleteDestination()) {
                $incomplete = 0;
                foreach ($view->destinations as $destination) {
                    if (!$destination['complete']) {
                        $incomplete++;
                    }
                }
                $out[] = __(':count destination(s) are not fully loaded — some units were left behind.', ['count' => $incomplete]);
            } else {
                $out[] = __('All destinations come out complete.');
            }
        }

        if ($view->fitsAll && $view->placedCount > 0) {
            $out[] = __('All packages fit inside the cargo box.');
            $out[] = __('Load the heaviest and largest packages first, following the loading order.');
            $out[] = __('First delivery stop is loaded last so it stays near the door (LIFO).');
        }

        return $out;
    }

    /**
     * Porcentaje entero (0..∞) a partir de una fracción 0..1+ para mostrar en las sugerencias.
     */
    private function pct(float $fraction): int
    {
        return (int) round($fraction * 100.0);
    }

    /**
     * Plan vacío pero válido (sin cajas): para cuando no hay vehículo elegido o la lectura falla.
     *
     * @return array<string, mixed>
     */
    private function emptyPlan(string $planDate): array
    {
        return [
            'vehicle' => [
                'plate' => null,
                'cargo_l_cm' => null,
                'cargo_w_cm' => null,
                'cargo_h_cm' => null,
                'capacity_kg' => 0.0,
                'capacity_m3' => 0.0,
            ],
            'boxes' => [],
            'unplaced' => [],
            'used_kg' => 0.0,
            'used_m3' => 0.0,
            'volume_pct' => 0.0,
            'weight_pct' => 0.0,
            'geometric_utilization' => null,
            'plan_date' => $planDate,
            'metrics' => [
                'cg_x_cm' => null,
                'cg_y_cm' => null,
                'cg_z_cm' => null,
                'cg_length_fraction' => null,
                'cg_width_fraction' => null,
                'cg_height_fraction' => null,
                'front_axle_share' => 0.5,
                'rear_axle_share' => 0.5,
            ],
            'destinations' => [],
            'facts' => [
                'plan_exists' => false,
                'fits_all' => true,
                'placed_count' => 0,
                'overflow_units' => 0,
                'no_dimension_units' => 0,
                'has_cargo_dimensions' => false,
                'incomplete_destinations' => 0,
            ],
            'suggestions' => [__('No plan for this vehicle on this date.')],
        ];
    }

    /**
     * Datos del primer pintado: opciones del selector, vehículo/fecha elegidos y el plan inicial. El
     * navegador refresca el plan al cambiar de vehículo o de fecha.
     *
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $vehicleId = $this->vehicleId ?? '';
        $planDate = $this->planDate ?? date('Y-m-d');

        return [
            'vehicleOptions' => $this->vehicleOptions(),
            'vehicleId' => $vehicleId,
            'planDate' => $planDate,
            'initialPlan' => $vehicleId !== '' ? $this->loadPlan($vehicleId, $planDate) : $this->emptyPlan($planDate),
        ];
    }
}
