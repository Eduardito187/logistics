<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Concerns\TuckedUnderHub;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Logistics\Replenishment\Application\Query\ListDemandForecasts\ListDemandForecasts;
use Logistics\Replenishment\Application\ReadModel\DemandForecastView;
use Logistics\Replenishment\Presentation\Filament\Support\ReplenishmentReadNames;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Throwable;

/**
 * Pronósticos de demanda (C2-evo): tablero de SOLO lectura que lista el READ MODEL ya calculado de demanda
 * por SKU×nodo (suavizado SES o estacional semanal), SIN recomputar. Lee por el QueryBus
 * ({@see ListDemandForecasts}); no es un CRUD ni toca dominio/infra directo.
 *
 * El detalle es una TABLA nativa de Filament (orden por demanda/horizonte, búsqueda por SKU y paginación
 * reales); el método y el nodo se eligen por una acción de cabecera (filtro). El producto se muestra
 * «Nombre · SKU» y el nodo por nombre (select buscable con datos reales), NUNCA por UUID.
 *
 * Texto visible en inglés (regla 5); comentarios en español (regla 6); alcance de oficina ({@see OfficeOnly}).
 */
final class DemandForecasts extends Page implements HasActions, HasForms, HasTable
{
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;
    use OfficeOnly;
    use TuckedUnderHub;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-presentation-chart-line';

    protected string $view = 'filament.pages.demand-forecasts';

    /** Nodo elegido (id); null = todos los nodos. Se muestra por nombre, nunca el UUID. */
    public ?string $nodeId = null;

    /** Método de pronóstico elegido (ses|seasonal_weekly); null = todos. */
    public ?string $method = null;

    // Tucado: se alcanza desde el hub de sección InboundSupplyHub, no desde el menú global.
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
        return 24;
    }

    public static function getNavigationLabel(): string
    {
        return __('Demand forecasts');
    }

    public function getTitle(): string
    {
        return __('Demand forecasts');
    }

    public function getSubheading(): string
    {
        return __('Latest demand forecast per SKU and node — smoothed, not recomputed.');
    }

    /**
     * Acción de cabecera "Filters": elige el método de pronóstico y, opcionalmente, un nodo (por nombre).
     *
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('filters')
                ->label(__('Filters'))
                ->icon('heroicon-o-funnel')
                ->color('gray')
                ->modalHeading(__('Forecast filters'))
                ->modalSubmitActionLabel(__('Apply'))
                ->fillForm(fn (): array => [
                    'method' => $this->method,
                    'node_id' => $this->nodeId,
                ])
                ->schema([
                    Select::make('method')
                        ->label(__('Method'))
                        ->native(false)
                        ->placeholder(__('All methods'))
                        ->options([
                            'ses' => __('Simple smoothing (SES)'),
                            'seasonal_weekly' => __('Seasonal (weekly)'),
                        ]),
                    Select::make('node_id')
                        ->label(__('Node'))
                        ->native(false)
                        ->searchable()
                        ->placeholder(__('All nodes'))
                        ->options(fn (): array => self::nodeOptions()),
                ])
                ->action(function (array $data): void {
                    $method = $data['method'] ?? null;
                    $this->method = is_string($method) && $method !== '' ? $method : null;
                    $node = $data['node_id'] ?? null;
                    $this->nodeId = is_string($node) && $node !== '' ? $node : null;
                }),
        ];
    }

    /**
     * Tabla del detalle (datos a medida de ListDemandForecasts): toma las filas ya calculadas y aplica
     * búsqueda por SKU, orden (demanda/horizonte/frescura/SKU) y paginación en memoria. Clave estable por
     * SKU + nodo.
     */
    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator => $this->forecastRecords($page, $recordsPerPage, $search, $sortColumn, $sortDirection))
            ->columns([
                TextColumn::make('sku')
                    ->label(__('Product'))
                    // El nodo/producto se resuelven a su etiqueta legible; nunca se muestra el UUID ni el SKU solo.
                    ->formatStateUsing(static fn (mixed $state): string => ReplenishmentReadNames::productLabel((string) $state))
                    ->searchable()
                    ->sortable()
                    ->wrap(),
                TextColumn::make('node_id')
                    ->label(__('Node'))
                    ->formatStateUsing(static fn (mixed $state): string => ReplenishmentReadNames::nodeLabel((string) $state))
                    ->sortable(),
                TextColumn::make('avg_daily_demand')
                    ->label(__('Avg daily demand'))
                    ->alignEnd()
                    ->sortable()
                    ->formatStateUsing(static fn (mixed $state): string => number_format((float) $state, 2)),
                TextColumn::make('estimated_demand')
                    ->label(__('Estimated (horizon)'))
                    ->alignEnd()
                    ->sortable()
                    ->formatStateUsing(static fn (mixed $state): string => number_format((float) $state, 2)),
                TextColumn::make('horizon_days')
                    ->label(__('Horizon (days)'))
                    ->numeric()
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('confidence')
                    ->label(__('Confidence'))
                    ->badge()
                    ->color(static fn (mixed $state): string => match ((string) $state) {
                        'high' => 'success',
                        'medium' => 'warning',
                        'low' => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(static fn (mixed $state): string => self::confidenceLabel((string) $state))
                    ->sortable(),
                TextColumn::make('method')
                    ->label(__('Method'))
                    ->badge()
                    ->color(static fn (mixed $state): string => (string) $state === 'seasonal_weekly' ? 'info' : 'gray')
                    ->formatStateUsing(static fn (mixed $state): string => self::methodLabel((string) $state))
                    ->sortable(),
                TextColumn::make('calculated_at')
                    ->label(__('Calculated'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->defaultSort('estimated_demand', 'desc')
            ->paginated([25, 50, 100])
            ->emptyStateHeading(__('No demand forecasts yet.'))
            ->emptyStateDescription(__('Forecasts appear here once the demand job has run for the selected method and node.'))
            ->emptyStateIcon('heroicon-o-presentation-chart-line');
    }

    /**
     * Filas del pronóstico ya calculadas, memoizadas por request (un solo viaje al QueryBus por render).
     * Aplica los filtros vigentes (método, nodo). Tolerante a fallos de lectura: devuelve lista vacía.
     *
     * @return list<array{sku: string, node_id: string, avg_daily_demand: float, estimated_demand: float, horizon_days: int, confidence: string, method: string, calculated_at: string}>
     */
    #[Computed]
    public function forecastRows(): array
    {
        try {
            /** @var list<DemandForecastView> $views */
            $views = app(QueryBus::class)->ask(new ListDemandForecasts(
                nodeId: $this->nodeId,
                method: $this->method,
            ));
        } catch (Throwable) {
            return [];
        }

        $rows = [];
        foreach ($views as $view) {
            $rows[] = [
                'sku' => $view->sku,
                'node_id' => $view->nodeId,
                'avg_daily_demand' => $view->avgDailyDemand,
                'estimated_demand' => $view->estimatedDemand,
                'horizon_days' => $view->horizonDays,
                'confidence' => $view->confidence,
                'method' => $view->method,
                'calculated_at' => $view->calculatedAt,
            ];
        }

        return $rows;
    }

    /**
     * Resuelve la página pedida por la tabla sobre las filas ya calculadas: búsqueda por SKU, orden por las
     * columnas numéricas / texto / fecha, y paginación en memoria.
     *
     * @return LengthAwarePaginator<string, array<string, mixed>>
     */
    private function forecastRecords(int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator
    {
        $all = Collection::make($this->forecastRows());

        $term = trim((string) $search);
        if ($term !== '') {
            $needle = mb_strtolower($term);
            $all = $all->filter(static fn (array $row): bool => str_contains(mb_strtolower((string) ($row['sku'] ?? '')), $needle))->values();
        }

        $sortable = ['sku', 'node_id', 'avg_daily_demand', 'estimated_demand', 'horizon_days', 'confidence', 'method', 'calculated_at'];
        $column = in_array($sortColumn, $sortable, true) ? $sortColumn : 'estimated_demand';
        $descending = $sortDirection === null ? ($column === 'estimated_demand') : ($sortDirection === 'desc');
        $all = $all->sortBy($column, SORT_REGULAR, $descending)->values();

        $total = $all->count();

        /** @var array<string, array<string, mixed>> $records */
        $records = [];
        foreach ($all->forPage($page, $recordsPerPage) as $row) {
            $key = 'forecast:'.hash('sha256', (string) ($row['sku'] ?? '').'|'.(string) ($row['node_id'] ?? ''));
            $records[$key] = $row;
        }

        return new LengthAwarePaginator($records, $total, $recordsPerPage, $page);
    }

    /** Etiqueta legible del método de pronóstico. */
    private static function methodLabel(string $method): string
    {
        return match ($method) {
            'ses' => __('Simple (SES)'),
            'seasonal_weekly' => __('Seasonal'),
            default => $method,
        };
    }

    /** Etiqueta legible de la confianza del pronóstico. */
    private static function confidenceLabel(string $confidence): string
    {
        return match ($confidence) {
            'high' => __('High'),
            'medium' => __('Medium'),
            'low' => __('Low'),
            default => $confidence,
        };
    }

    /**
     * Opciones id→"nombre (código)" de los nodos de la red para el select del filtro, por el helper de
     * nombres de reabastecimiento (cacheado, nunca el UUID). Tolerante: vacío si no resuelve.
     *
     * @return array<string, string>
     */
    private static function nodeOptions(): array
    {
        try {
            return ReplenishmentReadNames::nodeMap();
        } catch (Throwable) {
            return [];
        }
    }
}
