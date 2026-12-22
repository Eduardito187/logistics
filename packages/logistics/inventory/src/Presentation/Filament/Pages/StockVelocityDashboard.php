<?php

declare(strict_types=1);

namespace Logistics\Inventory\Presentation\Filament\Pages;

use App\Filament\Concerns\TuckedUnderHub;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\DatePicker;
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
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Logistics\Inventory\Application\Query\GetSkuVelocity\GetSkuVelocity;
use Logistics\Inventory\Application\ReadModel\SkuVelocityView;
use Logistics\Inventory\Presentation\Filament\Support\InventoryProductNames;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Throwable;

/**
 * Cockpit "Stock velocity (ABC)" (grupo Operations): tablero de SOLO lectura que deriva, del ledger de
 * movimientos, la salida por SKU en un rango y su clasificación ABC (Pareto). No es un CRUD ni una
 * proyección persistida: la clasificación se calcula on-demand por el QueryBus (GetSkuVelocity).
 *
 * El rango de fechas y el almacén se eligen por una acción de cabecera (filtro); por defecto, los últimos
 * 30 días y todos los almacenes. El detalle por SKU es una TABLA nativa de Filament (orden por salida/SKU,
 * búsqueda por SKU y paginación reales); la cabecera muestra tiles (salida total, nº de SKUs A/B/C) y un
 * visual ABC simple (barras en la vista, sin librería de gráficos).
 *
 * Texto visible en inglés (regla 5); comentarios en español (regla 6). El producto se muestra «Nombre (SKU)»
 * y el almacén por nombre (select buscable con datos reales), nunca por UUID.
 */
final class StockVelocityDashboard extends Page implements HasActions, HasForms, HasTable
{
    use TuckedUnderHub;
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;
    use OfficeOnly;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-chart-bar';

    protected string $view = 'logistics-inventory::filament.pages.stock-velocity-dashboard';

    /** Fecha inicial del rango (Y-m-d). Null se resuelve a hace 30 días al consultar. */
    public ?string $from = null;

    /** Fecha final del rango (Y-m-d). Null se resuelve a hoy al consultar. */
    public ?string $to = null;

    /** Almacén elegido (id); null = todos los almacenes. Se muestra por nombre, nunca el UUID. */
    public ?string $warehouseId = null;

    public function mount(): void
    {
        // Rango por defecto: últimos 30 días (coincide con el default del query handler).
        $this->from = date('Y-m-d', strtotime('-30 days'));
        $this->to = date('Y-m-d');
    }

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
        return 21;
    }

    public static function getNavigationLabel(): string
    {
        return __('Stock velocity (ABC)');
    }

    public function getTitle(): string
    {
        return __('Stock velocity (ABC)');
    }

    /**
     * Acción de cabecera "Filters": elige el rango de fechas y, opcionalmente, un almacén (por nombre).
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
                ->modalHeading(__('Velocity filters'))
                ->modalSubmitActionLabel(__('Apply'))
                ->fillForm(fn (): array => [
                    'from' => $this->from,
                    'to' => $this->to,
                    'warehouse_id' => $this->warehouseId,
                ])
                ->schema([
                    DatePicker::make('from')
                        ->label(__('From'))
                        ->native(false)
                        ->default(date('Y-m-d', strtotime('-30 days')))
                        ->required(),
                    DatePicker::make('to')
                        ->label(__('To'))
                        ->native(false)
                        ->default(date('Y-m-d'))
                        ->required(),
                    Select::make('warehouse_id')
                        ->label(__('Warehouse'))
                        ->native(false)
                        ->searchable()
                        ->placeholder(__('All warehouses'))
                        ->options(fn (): array => self::warehouseOptions()),
                ])
                ->action(function (array $data): void {
                    $this->from = substr((string) $data['from'], 0, 10);
                    $this->to = substr((string) $data['to'], 0, 10);
                    $warehouse = $data['warehouse_id'] ?? null;
                    $this->warehouseId = is_string($warehouse) && $warehouse !== '' ? $warehouse : null;
                }),
        ];
    }

    /**
     * Tabla del detalle por SKU (datos a medida de GetSkuVelocity): toma las filas ya clasificadas (ABC) y
     * aplica búsqueda por SKU, orden (salida/SKU/movimientos) y paginación en memoria. Clave estable por SKU.
     */
    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator => $this->velocityRecords($page, $recordsPerPage, $search, $sortColumn, $sortDirection))
            ->columns([
                TextColumn::make('sku')
                    ->label(__('Product'))
                    // Los nombres de la página ya se resolvieron EN LOTE en velocityRecords() (un solo WHERE IN
                    // que calienta el caché por SKU); aquí `label()` solo lee ese caché, sin consultar por fila.
                    ->formatStateUsing(static fn (mixed $state): string => InventoryProductNames::label((string) $state))
                    ->searchable()
                    ->sortable()
                    ->wrap(),
                TextColumn::make('abc_class')
                    ->label(__('ABC class'))
                    ->badge()
                    ->color(static fn (mixed $state): string => self::abcColor((string) $state))
                    ->sortable(),
                TextColumn::make('outflow_qty')
                    ->label(__('Outflow'))
                    ->numeric()
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('movements')
                    ->label(__('Movements'))
                    ->numeric()
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('share_pct')
                    ->label(__('Share'))
                    ->alignEnd()
                    ->sortable()
                    ->formatStateUsing(static fn (mixed $state): string => number_format((float) $state, 2).'%'),
            ])
            ->defaultSort('outflow_qty', 'desc')
            ->paginated([25, 50, 100])
            ->emptyStateHeading(__('No stock movements in this range.'))
            ->emptyStateDescription(__('Outflow (picked units) by SKU appears here once goods leave the warehouse in the selected range.'))
            ->emptyStateIcon('heroicon-o-chart-bar');
    }

    /**
     * Datos de la vista: KPIs de cabecera, barras del visual ABC y las etiquetas del filtro vigente. La tabla
     * del detalle la renderiza Filament aparte (`$this->table`).
     *
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $rows = $this->velocityRows();

        $totalOutflow = 0;
        $counts = ['A' => 0, 'B' => 0, 'C' => 0];
        foreach ($rows as $row) {
            $totalOutflow += $row['outflow_qty'];
            $class = $row['abc_class'];
            if (isset($counts[$class])) {
                $counts[$class]++;
            }
        }

        $skuTotal = count($rows);

        return [
            'from' => $this->from,
            'to' => $this->to,
            'warehouseLabel' => $this->warehouseId === null
                ? __('All warehouses')
                : (self::warehouseOptions()[$this->warehouseId] ?? __('Unknown warehouse')),
            'totalOutflow' => $totalOutflow,
            'skuTotal' => $skuTotal,
            'classCounts' => $counts,
            // Barras del visual ABC: reparto de SKUs por clase, como porcentaje del total (0 si no hay filas).
            'classBars' => [
                'A' => $this->barPct($counts['A'], $skuTotal),
                'B' => $this->barPct($counts['B'], $skuTotal),
                'C' => $this->barPct($counts['C'], $skuTotal),
            ],
        ];
    }

    /**
     * Filas de velocidad por SKU con su clase ABC y la cuota, memoizadas por request (un solo viaje al
     * QueryBus por render). Tolerante a fallos de lectura: devuelve lista vacía.
     *
     * @return list<array{sku: string, outflow_qty: int, movements: int, abc_class: string, share_pct: float}>
     */
    #[Computed]
    public function velocityRows(): array
    {
        try {
            /** @var list<SkuVelocityView> $views */
            $views = app(QueryBus::class)->ask(new GetSkuVelocity(
                from: $this->from,
                to: $this->to,
                warehouseId: $this->warehouseId,
            ));
        } catch (Throwable) {
            return [];
        }

        $rows = [];
        foreach ($views as $view) {
            $rows[] = [
                'sku' => $view->sku,
                'outflow_qty' => $view->outflowQty,
                'movements' => $view->movements,
                'abc_class' => $view->abcClass,
                'share_pct' => $view->sharePct,
            ];
        }

        return $rows;
    }

    /**
     * Resuelve la página pedida por la tabla sobre las filas ya clasificadas. Búsqueda por SKU, orden por
     * las columnas numéricas o el SKU, y paginación en memoria.
     *
     * @return LengthAwarePaginator<string, array<string, mixed>>
     */
    private function velocityRecords(int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator
    {
        $all = Collection::make($this->velocityRows());

        $term = trim((string) $search);
        if ($term !== '') {
            $needle = mb_strtolower($term);
            $all = $all->filter(static fn (array $row): bool => str_contains(mb_strtolower((string) ($row['sku'] ?? '')), $needle))->values();
        }

        $column = in_array($sortColumn, ['sku', 'abc_class', 'outflow_qty', 'movements', 'share_pct'], true) ? $sortColumn : 'outflow_qty';
        $descending = $sortDirection === null ? ($column === 'outflow_qty') : ($sortDirection === 'desc');
        $all = $all->sortBy($column, SORT_REGULAR, $descending)->values();

        $total = $all->count();

        $pageRows = $all->forPage($page, $recordsPerPage)->values()->all();

        // Resuelve EN LOTE los nombres de los SKUs de ESTA página (un solo WHERE IN) para calentar el caché
        // por SKU; así la columna no consulta por fila. No se vuelca al row: la columna lee `label()`.
        InventoryProductNames::labels(array_values(array_map(
            static fn (array $row): string => (string) ($row['sku'] ?? ''),
            $pageRows,
        )));

        /** @var array<string, array<string, mixed>> $records */
        $records = [];
        foreach ($pageRows as $row) {
            $records['sku:'.hash('sha256', (string) ($row['sku'] ?? ''))] = $row;
        }

        return new LengthAwarePaginator($records, $total, $recordsPerPage, $page);
    }

    /**
     * Porcentaje entero de una parte sobre el total, para el ancho de las barras del visual ABC (0 si no hay
     * total). Se acota a 0–100.
     */
    private function barPct(int $part, int $total): int
    {
        if ($total <= 0) {
            return 0;
        }

        return (int) max(0, min(100, round(($part / $total) * 100)));
    }

    /**
     * Color del badge por clase ABC: A (más valiosa) destaca, C es neutra.
     */
    private static function abcColor(string $abcClass): string
    {
        return match ($abcClass) {
            'A' => 'success',
            'B' => 'warning',
            default => 'gray',
        };
    }

    /**
     * Opciones id→nombre de almacenes (network_nodes) para el select del filtro. Lectura cross-context
     * read-only (sin dep composer), tolerante a tabla ausente; nunca muestra el UUID.
     *
     * @return array<string, string>
     */
    private static function warehouseOptions(): array
    {
        $options = [];
        try {
            foreach (DB::table('network_nodes')->orderBy('name')->get(['id', 'name']) as $row) {
                $options[(string) $row->id] = (string) $row->name;
            }
        } catch (Throwable) {
            return [];
        }

        return $options;
    }
}
