<?php

declare(strict_types=1);

namespace Logistics\FleetOps\Presentation\Filament\Pages;

use App\Filament\Concerns\TuckedUnderHub;
use App\Livewire\FleetDueMaintenanceTable;
use App\Livewire\FleetExpiringDocumentsTable;
use App\Livewire\FleetStaleOdometerTable;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Logistics\FleetOps\Application\Query\GetCarrierCostBreakdown\GetCarrierCostBreakdown;
use Logistics\FleetOps\Application\Query\GetCorridorCostBreakdown\GetCorridorCostBreakdown;
use Logistics\FleetOps\Application\Query\GetCorridorProfitability\GetCorridorProfitability;
use Logistics\FleetOps\Application\Query\GetCurrentFuelPrice\GetCurrentFuelPrice;
use Logistics\FleetOps\Application\Query\GetDailyFuelSpend\GetDailyFuelSpend;
use Logistics\FleetOps\Application\Query\GetVehicleCostBreakdown\GetVehicleCostBreakdown;
use Logistics\FleetOps\Application\Query\GetVehicleCostSummary\GetVehicleCostSummary;
use Logistics\FleetOps\Application\ReadModel\CarrierCostBreakdownView;
use Logistics\FleetOps\Application\ReadModel\CorridorCostBreakdownView;
use Logistics\FleetOps\Application\ReadModel\CorridorProfitabilityView;
use Logistics\FleetOps\Application\ReadModel\DailyFuelSpendView;
use Logistics\FleetOps\Application\ReadModel\FuelPriceView;
use Logistics\FleetOps\Application\ReadModel\VehicleCostBreakdownView;
use Logistics\FleetOps\Application\ReadModel\VehicleCostSummaryView;
use Logistics\FleetOps\Domain\ValueObject\FuelType;
use Logistics\FleetOps\Domain\ValueObject\MaintenanceType;
use Logistics\FleetOps\Presentation\Filament\Concerns\BuildsFleetMaintenanceActions;
use Logistics\FleetOps\Presentation\Filament\Resources\MaintenanceOrderResource;
use Logistics\FleetOps\Presentation\Filament\Resources\OdometerReadingResource;
use Logistics\FleetOps\Presentation\Filament\Support\VehiclePlates;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Throwable;

/**
 * Cockpit de SALUD de flota del admin (operaciones-primero).
 *
 * La página se ordena por lo que requiere acción AHORA y deja los KPIs de costo al final. Las tres listas de
 * excepciones son ahora tablas Filament anidadas (orden/búsqueda/paginación reales), no tablas HTML a mano:
 *   1. Mantenimientos vencidos / por vencer → {@see FleetDueMaintenanceTable}, con la acción
 *      por fila «Schedule order» que despacha ScheduleMaintenance al bus CQRS.
 *   2. Licencias y documentos por vencer o vencidos → {@see FleetExpiringDocumentsTable}
 *      (contexto fleet, SOLO lectura cross-context por el QueryBus; no se duplica la lógica de dominio).
 *   3. Vehículos sin lectura de odómetro reciente → {@see FleetStaleOdometerTable}, con la
 *      acción por fila «Record odometer» que despacha RecordOdometer.
 *   4. KPI de combustible del día (GetDailyFuelSpend) con el precio de diésel vigente (GetCurrentFuelPrice).
 *   5. Resumen de costos (TCO) y costo por km de un vehículo en un rango (GetVehicleCostSummary): se mantiene,
 *      pero movido debajo de las excepciones.
 *
 * Nota de arquitectura: los números salen del lado de lectura CQRS (QueryBus) y las mutaciones del lado de
 * escritura (CommandBus); nunca se escribe el agregado desde aquí. Las dos acciones transaccionales (agendar
 * mantenimiento y registrar odómetro) comparten su formulario y su despacho con las tablas anidadas vía
 * {@see BuildsFleetMaintenanceActions}: aquí se montan como acciones de CABECERA (cualquier vehículo) y en las
 * tablas como acciones POR FILA (vehículo precargado). Texto visible en inglés (regla 5); comentarios en
 * español (regla 6).
 */
final class FleetCostDashboard extends Page
{
    use TuckedUnderHub;
    use BuildsFleetMaintenanceActions;
    use OfficeOnly;

    /**
     * Clave de caché de la proyección "última lectura por vehículo" (se invalida al registrar una lectura).
     * Sigue viviendo aquí porque la comparten {@see BuildsFleetMaintenanceActions} (al registrar odómetro) y
     * {@see FleetStaleOdometerTable} (al leer los atrasados).
     */
    public const LAST_READS_CACHE_KEY = 'fleet-cost:odometer-last-reads';

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-heart';

    protected string $view = 'fleetops.filament.pages.fleet-cost-dashboard';

    /**
     * Último resumen de costos calculado, en forma primitiva lista para la vista (o null si aún no se
     * pidió ninguno). Se cachea la forma primitiva, nunca el objeto de dominio (regla 7 de CLAUDE.md).
     *
     * @var array<string, string>|null
     */
    public ?array $summary = null;

    /**
     * Último desglose de costos (por vehículo / corredor / tercero) y rentabilidad por corredor calculado
     * para un rango, en forma primitiva lista para la vista (o null si aún no se pidió). Se cachea la
     * forma primitiva, nunca objetos de dominio (regla 7 de CLAUDE.md).
     *
     * @var array<string, mixed>|null
     */
    public ?array $breakdown = null;

    // Fuera del menú lateral (rediseño: solo hubs en la barra): su casa es la tarjeta «Fleet health» del hub
    // «Fleet & people». Sigue accesible desde ahí y por el buscador ⌘K.
    protected static bool $shouldRegisterNavigation = false;

    public static function getNavigationGroup(): string
    {
        return __('Fleet & people');
    }

    public static function getNavigationSort(): int
    {
        return 2;
    }

    public static function getNavigationLabel(): string
    {
        return __('Fleet health');
    }

    public function getTitle(): string
    {
        return __('Fleet health');
    }

    /**
     * Acciones de cabecera del cockpit: agendar mantenimiento, registrar odómetro, resumen de costos y
     * desglose/rentabilidad. Las de agendar y registrar precargan el vehículo cuando se montan con argumentos
     * (cualquier vehículo desde la cabecera); las tablas anidadas ofrecen las mismas como acciones POR FILA,
     * compartiendo formulario y despacho vía {@see BuildsFleetMaintenanceActions}.
     *
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            $this->scheduleMaintenanceAction(),
            $this->recordOdometerAction(),
            $this->costSummaryAction(),
            $this->costBreakdownAction(),
        ];
    }

    /**
     * Flujo "Cost & profitability": pide los desgloses de costo por vehículo/corredor/tercero y la
     * rentabilidad por corredor (GetVehicleCostBreakdown / GetCorridorCostBreakdown /
     * GetCarrierCostBreakdown / GetCorridorProfitability) al QueryBus para el rango elegido, y guarda el
     * resultado formateado en bolivianos para mostrarlo bajo el resumen por vehículo. La rentabilidad
     * muestra solo costo mientras no haya ingreso configurado (placeholder listo para enchufar ingreso).
     */
    public function costBreakdownAction(): Action
    {
        return Action::make('cost_breakdown')
            ->label(__('Cost & profitability'))
            ->icon('heroicon-o-chart-bar')
            ->color('gray')
            ->modalHeading(__('Cost & profitability by range'))
            ->modalSubmitActionLabel(__('Calculate'))
            ->schema([
                DatePicker::make('from')
                    ->label(__('From'))
                    ->native(false)
                    ->default(date('Y-m-01'))
                    ->required(),
                DatePicker::make('to')
                    ->label(__('To'))
                    ->native(false)
                    ->default(date('Y-m-d'))
                    ->required(),
            ])
            ->action(function (array $data): void {
                $from = substr((string) $data['from'], 0, 10);
                $to = substr((string) $data['to'], 0, 10);

                /** @var QueryBus $queryBus */
                $queryBus = app(QueryBus::class);

                /** @var VehicleCostBreakdownView $vehicles */
                $vehicles = $queryBus->ask(new GetVehicleCostBreakdown($from, $to));
                /** @var CorridorCostBreakdownView $corridors */
                $corridors = $queryBus->ask(new GetCorridorCostBreakdown($from, $to));
                /** @var CarrierCostBreakdownView $carriers */
                $carriers = $queryBus->ask(new GetCarrierCostBreakdown($from, $to));
                /** @var CorridorProfitabilityView $profitability */
                $profitability = $queryBus->ask(new GetCorridorProfitability($from, $to));

                $this->breakdown = [
                    'from' => $from,
                    'to' => $to,
                    'vehicles' => $this->formatVehicleLines($vehicles),
                    'corridors' => $this->formatCorridorLines($corridors),
                    'carriers' => $this->formatCarrierLines($carriers),
                    'profitability' => $this->formatProfitability($profitability),
                ];

                Notification::make()
                    ->title(__('Cost & profitability'))
                    ->success()
                    ->send();
            });
    }

    /**
     * Filas del desglose por vehículo, con la placa resuelta y los importes en bolivianos.
     *
     * @return list<array{vehicle: string, fuel: string, maintenance: string, expenses: string, total: string, kilometers: string, cost_per_km: string, currency: string}>
     */
    private function formatVehicleLines(VehicleCostBreakdownView $view): array
    {
        $rows = [];
        foreach ($view->lines as $line) {
            $rows[] = [
                'vehicle' => VehiclePlates::label($line->vehicleId) ?? '—',
                'fuel' => number_format($line->fuelCents / 100, 2),
                'maintenance' => number_format($line->maintenanceCents / 100, 2),
                'expenses' => number_format($line->expensesCents / 100, 2),
                'total' => number_format($line->totalCents / 100, 2),
                'kilometers' => number_format($line->kilometers),
                'cost_per_km' => $line->costPerKmCents === null ? '—' : number_format($line->costPerKmCents / 100, 2),
                'currency' => $line->currency,
            ];
        }

        return $rows;
    }

    /**
     * Filas del desglose por corredor, con los importes en bolivianos.
     *
     * @return list<array{corridor: string, departures: int, kilometers: string, deliveries: int, cost: string, cost_per_km: string, cost_per_delivery: string, currency: string}>
     */
    private function formatCorridorLines(CorridorCostBreakdownView $view): array
    {
        $rows = [];
        foreach ($view->lines as $line) {
            $rows[] = [
                'corridor' => $line->corridor,
                'departures' => $line->departures,
                'kilometers' => number_format($line->kilometers),
                'deliveries' => $line->deliveries,
                'cost' => number_format($line->costCents / 100, 2),
                'cost_per_km' => $line->costPerKmCents === null ? '—' : number_format($line->costPerKmCents / 100, 2),
                'cost_per_delivery' => $line->costPerDeliveryCents === null ? '—' : number_format($line->costPerDeliveryCents / 100, 2),
                'currency' => $line->currency,
            ];
        }

        return $rows;
    }

    /**
     * Filas del desglose por tercero (transportista), con los importes en bolivianos.
     *
     * @return list<array{carrier: string, settlements: int, corridors: int, cost: string, currency: string}>
     */
    private function formatCarrierLines(CarrierCostBreakdownView $view): array
    {
        $rows = [];
        foreach ($view->lines as $line) {
            $rows[] = [
                'carrier' => $line->carrierName ?? $line->carrierId,
                'settlements' => $line->settlements,
                'corridors' => $line->corridors,
                'cost' => number_format($line->costCents / 100, 2),
                'currency' => $line->currency,
            ];
        }

        return $rows;
    }

    /**
     * Rentabilidad por corredor formateada; el margen cae a '—' mientras no haya ingreso configurado.
     *
     * @return array{revenue_available: bool, currency: string, total_cost: string, total_revenue: string, total_margin: string, lines: list<array{corridor: string, deliveries: int, cost: string, revenue: string, margin: string, margin_ratio: string}>}
     */
    private function formatProfitability(CorridorProfitabilityView $view): array
    {
        $lines = [];
        foreach ($view->lines as $line) {
            $lines[] = [
                'corridor' => $line->corridor,
                'deliveries' => $line->deliveries,
                'cost' => number_format($line->costCents / 100, 2),
                'revenue' => $line->revenueCents === null ? '—' : number_format($line->revenueCents / 100, 2),
                'margin' => $line->marginCents === null ? '—' : number_format($line->marginCents / 100, 2),
                'margin_ratio' => $line->marginRatio === null ? '—' : number_format($line->marginRatio * 100, 1).'%',
            ];
        }

        return [
            'revenue_available' => $view->revenueAvailable,
            'currency' => $view->currency,
            'total_cost' => number_format($view->totalCostCents / 100, 2),
            'total_revenue' => $view->totalRevenueCents === null ? '—' : number_format($view->totalRevenueCents / 100, 2),
            'total_margin' => $view->totalMarginCents === null ? '—' : number_format($view->totalMarginCents / 100, 2),
            'lines' => $lines,
        ];
    }

    /**
     * Acción de CABECERA "Schedule order": agenda una orden de mantenimiento despachando ScheduleMaintenance
     * al bus CQRS. El formulario y el despacho son los compartidos por {@see BuildsFleetMaintenanceActions};
     * aquí el vehículo arranca vacío (cualquier vehículo), a diferencia de la acción por fila de la tabla.
     */
    public function scheduleMaintenanceAction(): Action
    {
        return Action::make('scheduleMaintenance')
            ->label(__('Schedule order'))
            ->icon('heroicon-o-wrench-screwdriver')
            ->color('warning')
            ->modalHeading(__('Schedule maintenance order'))
            ->modalSubmitActionLabel(__('Schedule'))
            // fillForm() reemplaza los ->default() del schema (Filament solo aplica defaults si el form se
            // llena sin estado), así que los defaults se repiten aquí junto al vehículo precargado.
            ->fillForm(static fn (array $arguments): array => [
                'vehicle_id' => self::vehicleArgument($arguments),
                'type' => MaintenanceType::Preventive->value,
                'scheduled_at' => now()->toDateTimeString(),
            ])
            ->schema($this->maintenanceFormSchema())
            ->action(fn (array $data) => $this->dispatchScheduleMaintenance($data));
    }

    /**
     * Acción de CABECERA "Record odometer": registra una lectura de odómetro despachando RecordOdometer.
     * El formulario y el despacho (con la invalidación del caché) son los compartidos por
     * {@see BuildsFleetMaintenanceActions}; aquí el vehículo arranca vacío.
     */
    public function recordOdometerAction(): Action
    {
        return Action::make('recordOdometer')
            ->label(__('Record odometer'))
            ->icon('heroicon-o-arrow-trending-up')
            ->modalHeading(__('Record odometer reading'))
            ->modalSubmitActionLabel(__('Record reading'))
            // fillForm() reemplaza los ->default() del schema: se repite aquí el default de la fecha de
            // lectura (si no, el modal abría con "Read at" vacío y fallaba la validación).
            ->fillForm(static fn (array $arguments): array => [
                'vehicle_id' => self::vehicleArgument($arguments),
                'read_at' => now()->toDateTimeString(),
            ])
            ->schema($this->odometerFormSchema())
            ->action(fn (array $data) => $this->dispatchRecordOdometer($data));
    }

    /**
     * Flujo "Cost summary": pide GetVehicleCostSummary al QueryBus para el vehículo y rango elegidos, y
     * guarda el resultado (formateado en bolivianos) para mostrarlo bajo las excepciones.
     */
    public function costSummaryAction(): Action
    {
        return Action::make('cost_summary')
            ->label(__('Cost summary'))
            ->icon('heroicon-o-calculator')
            ->color('gray')
            ->modalHeading(__('Vehicle cost summary'))
            ->modalSubmitActionLabel(__('Calculate'))
            ->schema([
                Select::make('vehicle_id')
                    ->label(__('Vehicle'))
                    ->native(false)
                    ->searchable()
                    ->required()
                    ->getSearchResultsUsing(static fn (string $search): array => VehiclePlates::search($search))
                    ->getOptionLabelUsing(static fn (string $value): ?string => VehiclePlates::label($value)),
                DatePicker::make('from')
                    ->label(__('From'))
                    ->native(false)
                    ->default(date('Y-m-01'))
                    ->required(),
                DatePicker::make('to')
                    ->label(__('To'))
                    ->native(false)
                    ->default(date('Y-m-d'))
                    ->required(),
            ])
            ->action(function (array $data): void {
                $vehicleId = (string) $data['vehicle_id'];
                $from = substr((string) $data['from'], 0, 10);
                $to = substr((string) $data['to'], 0, 10);

                /** @var QueryBus $queryBus */
                $queryBus = app(QueryBus::class);
                /** @var VehicleCostSummaryView $view */
                $view = $queryBus->ask(new GetVehicleCostSummary($vehicleId, $from, $to));

                $this->summary = [
                    'vehicle' => VehiclePlates::label($view->vehicleId) ?? '—',
                    'from' => $view->from,
                    'to' => $view->to,
                    'fuel' => number_format($view->fuelCents / 100, 2),
                    'maintenance' => number_format($view->maintenanceCents / 100, 2),
                    'expenses' => number_format($view->expensesCents / 100, 2),
                    'total' => number_format($view->totalCents / 100, 2),
                    'currency' => $view->currency,
                    'kilometers' => number_format($view->kilometers),
                    'cost_per_km' => $view->costPerKmCents === null
                        ? '—'
                        : number_format($view->costPerKmCents / 100, 2),
                ];

                Notification::make()
                    ->title(__('Cost summary'))
                    ->success()
                    ->send();
            });
    }

    /**
     * Datos para la vista: el KPI de combustible, las URLs de drill-down que se pasan a las tablas anidadas
     * y el resumen/desglose de costos ya calculado. Las tres listas de excepciones las obtienen por su cuenta
     * los componentes Livewire anidados (así se refrescan solos tras cada acción transaccional).
     *
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        return [
            'fuel' => $this->fuelKpi(),
            'ordersUrl' => $this->resourceIndexUrl(MaintenanceOrderResource::class),
            'readingsUrl' => $this->resourceIndexUrl(OdometerReadingResource::class),
            'summary' => $this->summary,
            'breakdown' => $this->breakdown,
        ];
    }

    /**
     * KPI de combustible del día: gasto de hoy y precio de diésel vigente, ambos tolerantes a fallos.
     *
     * @return array{date: string, spend: string, currency: string, price: string, price_currency: string}
     */
    private function fuelKpi(): array
    {
        $today = date('Y-m-d');

        /** @var QueryBus $queryBus */
        $queryBus = app(QueryBus::class);

        $spend = '—';
        $currency = 'BOB';
        try {
            /** @var DailyFuelSpendView $view */
            $view = $queryBus->ask(new GetDailyFuelSpend($today));
            $spend = number_format($view->totalCostCents / 100, 2);
            $currency = $view->currency;
        } catch (Throwable) {
            // Tabla ausente o lectura fallida: el KPI cae a '—' sin romper el cockpit.
        }

        $price = '—';
        $priceCurrency = $currency;
        try {
            $priceView = $queryBus->ask(new GetCurrentFuelPrice(FuelType::Diesel->value));
            if ($priceView instanceof FuelPriceView) {
                $price = number_format($priceView->priceCents / 100, 2);
                $priceCurrency = $priceView->currency;
            }
        } catch (Throwable) {
            // Sin precio vigente: se muestra '—'.
        }

        return [
            'date' => $today,
            'spend' => $spend,
            'currency' => $currency,
            'price' => $price,
            'price_currency' => $priceCurrency,
        ];
    }

    /**
     * URL del índice de un recurso para los enlaces de drill-down; null si la ruta no resuelve.
     *
     * @param class-string<\Filament\Resources\Resource> $resource
     */
    private function resourceIndexUrl(string $resource): ?string
    {
        try {
            return $resource::getUrl('index');
        } catch (Throwable) {
            return null;
        }
    }
}
