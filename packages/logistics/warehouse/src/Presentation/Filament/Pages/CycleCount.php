<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Filament\Pages;

use App\Filament\Concerns\TuckedUnderHub;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Warehouse\Application\Command\RecordCycleCount\RecordCycleCount;
use Logistics\Warehouse\Application\Query\ListCycleCounts\ListCycleCounts;
use Logistics\Warehouse\Application\Query\ResolveBarcode\ResolveBarcode;
use Logistics\Warehouse\Application\ReadModel\CycleCountView;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Presentation\Filament\Concerns\WarehouseKeeperOnly;
use Logistics\Warehouse\Presentation\Filament\Support\WarehouseProductNames;
use Throwable;

/**
 * Página "Cycle count" (grupo «Move goods»): registrar un conteo cíclico (lectura física) de un SKU en una
 * ubicación (F10.2), con un flujo SCAN-FIRST de cuerpo persistente: el foco vive en el input de ubicación;
 * se escanea ubicación + producto, se teclea la cantidad contada y, al Enter, se despacha RecordCycleCount
 * (firmado por el usuario autenticado) y la línea entra a un FEED vivo con su delta; el foco vuelve al inicio
 * sin cerrar nada. El nodo se elige una vez y se RECUERDA.
 *
 * Los "conteos recientes" (ListCycleCounts) son una TABLA NATIVA de Filament (orden/búsqueda/paginación
 * reales), con el producto «Nombre (SKU)». Se conserva la acción de cabecera ("Record count") con selects
 * buscables server-side como camino alternativo.
 *
 * Alcance: {@see WarehouseKeeperOnly} (W-053). La sección la ven oficina + almacenero; el conteo (ajusta
 * inventario) lo registra solo quien puede ajustar inventario. El conteo queda firmado por el usuario
 * autenticado (W-044), nunca null.
 *
 * Texto visible en inglés (regla 5); comentarios en español (regla 6). Nunca se muestra el UUID (el SKU se ve
 * como «Nombre (SKU)» y la ubicación por su código).
 */
final class CycleCount extends Page implements HasActions, HasForms, HasTable
{
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;
    use TuckedUnderHub;
    use WarehouseKeeperOnly;

    /** Tope de resultados por búsqueda de un select server-side (no vuelca el maestro completo en memoria). */
    private const int SEARCH_LIMIT = 25;

    /** Tope de conteos recientes leídos para la tabla y la resolución del delta del feed. */
    private const int RECENT_LIMIT = 200;

    /** Máximo de líneas que conserva el feed vivo de la sesión (lo más reciente primero). */
    private const int FEED_LIMIT = 30;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected string $view = 'logistics-warehouse::filament.pages.cycle-count';

    /** Nodo de trabajo, elegido una vez y recordado entre escaneos (nunca UUID a la vista). */
    public ?string $nodeId = null;

    /** Código de ubicación escaneado. */
    public string $scanLocation = '';

    /** Código de producto escaneado (barcode de fábrica o SKU directo). */
    public string $scanSku = '';

    /** Cantidad física contada. */
    public int $scanCounted = 0;

    /**
     * Feed vivo de los conteos de esta sesión, lo más reciente primero.
     *
     * @var list<array{product: string, location: string, delta: int, at: string}>
     */
    public array $feed = [];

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
        return 32;
    }

    public static function getNavigationLabel(): string
    {
        return __('Cycle count');
    }

    public function getTitle(): string
    {
        return __('Cycle count');
    }

    /**
     * Acción de cabecera: formulario de conteo cíclico (selects buscables). Solo para quien puede ajustar.
     *
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('recordCount')
                ->label(__('Record count'))
                ->icon('heroicon-o-clipboard-document-check')
                ->visible(static fn (): bool => self::canAdjustInventory())
                ->modalHeading(__('Record cycle count'))
                ->modalSubmitActionLabel(__('Record'))
                ->schema([
                    Select::make('location_id')
                        ->label(__('Location'))
                        // Búsqueda server-side por código (W-046): no carga el maestro completo en memoria.
                        ->getSearchResultsUsing(static fn (string $search): array => self::locationSearch($search))
                        ->getOptionLabelUsing(static fn (?string $value): ?string => self::locationLabel($value))
                        ->searchable()
                        ->required()
                        ->native(false),
                    Select::make('sku')
                        ->label(__('Product'))
                        ->helperText(__('Search the product being counted by name or SKU.'))
                        // SKU como select buscable con datos reales (W-043), no un TextInput libre.
                        ->getSearchResultsUsing(static fn (string $search): array => self::skuSearch($search))
                        ->getOptionLabelUsing(static fn (?string $value): ?string => $value !== null ? WarehouseProductNames::label($value) : null)
                        ->searchable()
                        ->required()
                        ->native(false),
                    TextInput::make('counted_quantity')
                        ->label(__('Counted quantity'))
                        ->numeric()
                        ->minValue(0)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $this->recordCount($data);
                }),
        ];
    }

    /**
     * Tabla nativa de los conteos recientes (datos a medida): toma las filas de ListCycleCounts y aplica
     * búsqueda (por producto), orden y paginación en memoria. Producto SIEMPRE «Nombre (SKU)».
     */
    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator => $this->recentCountRecords($page, $recordsPerPage, $search, $sortColumn, $sortDirection))
            ->columns([
                TextColumn::make('product')
                    ->label(__('Product'))
                    ->searchable()
                    ->sortable()
                    ->wrap(),
                TextColumn::make('location')
                    ->label(__('Location'))
                    ->sortable(),
                TextColumn::make('system')
                    ->label(__('System'))
                    ->numeric()
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('counted')
                    ->label(__('Counted'))
                    ->numeric()
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('delta')
                    ->label(__('Delta'))
                    ->alignEnd()
                    ->sortable()
                    ->formatStateUsing(static fn (mixed $state): string => ((int) $state > 0 ? '+' : '').number_format((int) $state))
                    ->color(static fn (mixed $state): string => match (true) {
                        (int) $state > 0 => 'success',
                        (int) $state < 0 => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('counted_at')
                    ->label(__('Counted at'))
                    ->sortable(),
            ])
            ->defaultSort('counted_at', 'desc')
            ->paginated([25, 50, 100])
            ->emptyStateHeading(__('No cycle counts recorded yet.'))
            ->emptyStateIcon('heroicon-o-clipboard-document-check');
    }

    /**
     * Registra el conteo del escaneo: resuelve la ubicación por código y el producto por barcode o SKU, despacha
     * RecordCycleCount firmado por el usuario autenticado y suma la línea (con delta) al feed vivo. El foco vuelve
     * al input de ubicación. Tolerante a fallos.
     */
    public function recordScan(): void
    {
        if (!self::canAdjustInventory()) {
            Notification::make()->title(__('You are not allowed to adjust inventory.'))->danger()->send();

            return;
        }

        $locationCode = trim($this->scanLocation);
        $scanned = trim($this->scanSku);
        $counted = $this->scanCounted >= 0 ? $this->scanCounted : 0;

        if ($locationCode === '') {
            Notification::make()->title(__('Scan a location first.'))->warning()->send();
            $this->dispatch('cyclecount-focus-location');

            return;
        }
        if ($scanned === '') {
            Notification::make()->title(__('Scan a product first.'))->warning()->send();
            $this->dispatch('cyclecount-focus-sku');

            return;
        }

        $locationId = self::resolveLocationId($locationCode, trim(self::asString($this->nodeId)));
        if ($locationId === null) {
            Notification::make()->title(__('Unknown location'))->body(__('No active location matches that code.'))->danger()->send();
            $this->dispatch('cyclecount-focus-location');

            return;
        }

        // El producto se resuelve por barcode (ResolveBarcode); si no mapea, se usa lo escaneado como SKU directo.
        $sku = self::resolveSku($scanned) ?? $scanned;

        try {
            app(CommandBus::class)->dispatch(new RecordCycleCount(
                locationId: $locationId,
                sku: $sku,
                countedQuantity: $counted,
                countedBy: self::currentActor(),
            ));
        } catch (WarehouseException $e) {
            Notification::make()->title(__('Cycle count failed'))->body($e->getMessage())->danger()->send();
            $this->dispatch('cyclecount-focus-location');

            return;
        } catch (Throwable) {
            Notification::make()->title(__('Cycle count failed'))->danger()->send();
            $this->dispatch('cyclecount-focus-location');

            return;
        }

        $delta = self::latestDelta($locationId, $sku);

        array_unshift($this->feed, [
            'product' => WarehouseProductNames::label($sku),
            'location' => $locationCode,
            'delta' => $delta,
            'at' => Carbon::now()->format('H:i:s'),
        ]);
        $this->feed = array_slice($this->feed, 0, self::FEED_LIMIT);

        Notification::make()
            ->title(__('Cycle count recorded'))
            ->body(__('Counted :quantity of :product', ['quantity' => $counted, 'product' => WarehouseProductNames::label($sku)]))
            ->success()
            ->send();

        // Listo para el próximo conteo: se limpia el renglón y el foco vuelve a la ubicación.
        $this->scanLocation = '';
        $this->scanSku = '';
        $this->scanCounted = 0;
        $this->dispatch('cyclecount-focus-location');
    }

    /**
     * Despacha el conteo del formulario completo (firmado por el usuario autenticado) y notifica el resultado.
     *
     * @param array<string, mixed> $data
     */
    private function recordCount(array $data): void
    {
        // Doble puerta: además de ocultar la acción, se re-verifica el permiso al ejecutar (defensa en profundidad).
        if (!self::canAdjustInventory()) {
            Notification::make()->title(__('You are not allowed to adjust inventory.'))->danger()->send();

            return;
        }

        $locationId = trim(self::asString($data['location_id'] ?? ''));
        $sku = trim(self::asString($data['sku'] ?? ''));
        $counted = (int) ($data['counted_quantity'] ?? 0);

        try {
            app(CommandBus::class)->dispatch(new RecordCycleCount(
                locationId: $locationId,
                sku: $sku,
                countedQuantity: $counted,
                // Firma del conteo: el usuario autenticado del admin (W-044), nunca null en uso real.
                countedBy: self::currentActor(),
            ));
        } catch (WarehouseException $e) {
            Notification::make()->title(__('Cycle count failed'))->body($e->getMessage())->danger()->send();

            return;
        } catch (Throwable) {
            Notification::make()->title(__('Cycle count failed'))->danger()->send();

            return;
        }

        Notification::make()
            ->title(__('Cycle count recorded'))
            ->body(__('Counted :quantity of :product', ['quantity' => $counted, 'product' => WarehouseProductNames::label($sku)]))
            ->success()
            ->send();
    }

    /**
     * Resuelve la página pedida por la tabla sobre los conteos recientes (ListCycleCounts), con búsqueda por
     * producto, orden y paginación en memoria. Producto «Nombre (SKU)». Tolerante a fallos de lectura.
     *
     * @return LengthAwarePaginator<string, array<string, mixed>>
     */
    private function recentCountRecords(int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator
    {
        $all = Collection::make($this->recentRows());

        $term = trim((string) $search);
        if ($term !== '') {
            $needle = mb_strtolower($term);
            $all = $all->filter(static fn (array $row): bool => str_contains(mb_strtolower((string) ($row['product'] ?? '')), $needle))->values();
        }

        $column = in_array($sortColumn, ['product', 'location', 'system', 'counted', 'delta', 'counted_at'], true) ? $sortColumn : 'counted_at';
        $all = $all->sortBy($column, SORT_REGULAR, ($sortDirection ?? 'desc') === 'desc')->values();

        $total = $all->count();

        /** @var array<string, array<string, mixed>> $records */
        $records = [];
        foreach ($all->forPage($page, $recordsPerPage) as $row) {
            $records['count:'.(string) ($row['id'] ?? '')] = $row;
        }

        return new LengthAwarePaginator($records, $total, $recordsPerPage, $page);
    }

    /**
     * Conteos recientes ya en forma de fila para la tabla (producto legible, ubicación por código,
     * sistema/contada/delta). Tolerante a fallos de lectura.
     *
     * @return list<array{id: string, product: string, location: string, system: int, counted: int, delta: int, counted_at: string}>
     */
    private function recentRows(): array
    {
        try {
            /** @var list<CycleCountView> $views */
            $views = app(QueryBus::class)->ask(new ListCycleCounts(limit: self::RECENT_LIMIT));
        } catch (Throwable) {
            return [];
        }

        // Nombres resueltos EN LOTE para los SKUs de la página (un solo WHERE IN), nunca un WHERE por fila.
        $labels = WarehouseProductNames::labels(array_values(array_map(
            static fn (CycleCountView $view): string => $view->sku,
            $views,
        )));

        $rows = [];
        foreach ($views as $view) {
            $rows[] = [
                'id' => $view->id,
                'product' => $labels[$view->sku] ?? $view->sku,
                'location' => $view->locationCode !== '' ? $view->locationCode : __('Unknown location'),
                'system' => $view->systemQuantity,
                'counted' => $view->countedQuantity,
                'delta' => $view->delta,
                'counted_at' => $view->countedAt,
            ];
        }

        return $rows;
    }

    /**
     * Delta del conteo recién registrado (busca en los recientes por ubicación + SKU, el más nuevo). 0 si no se
     * puede leer. Tolerante a fallos.
     */
    private static function latestDelta(string $locationId, string $sku): int
    {
        try {
            /** @var list<CycleCountView> $views */
            $views = app(QueryBus::class)->ask(new ListCycleCounts(limit: self::RECENT_LIMIT));
        } catch (Throwable) {
            return 0;
        }

        foreach ($views as $view) {
            if ($view->locationId === $locationId && $view->sku === $sku) {
                return $view->delta;
            }
        }

        return 0;
    }

    /**
     * Identificador del usuario autenticado para firmar el conteo (id del admin), o null si no hay sesión.
     */
    private static function currentActor(): ?string
    {
        $id = Auth::id();

        return $id !== null ? (string) $id : null;
    }

    /**
     * id de una ubicación ACTIVA por su código exacto, acotada a un nodo si se indicó. null si no existe.
     * Tolerante a fallos.
     */
    private static function resolveLocationId(string $code, string $nodeId): ?string
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }

        try {
            $query = DB::table('warehouse_locations')->where('active', true)->where('code', $code);
            if ($nodeId !== '') {
                $query->where('node_id', $nodeId);
            }
            /** @var \stdClass|null $row */
            $row = $query->first(['id']);
        } catch (Throwable) {
            return null;
        }

        return $row !== null ? (string) $row->id : null;
    }

    /**
     * Resultados de búsqueda de ubicaciones ACTIVAS por código (server-side). id→código; nunca el UUID.
     *
     * @return array<string, string>
     */
    private static function locationSearch(string $search): array
    {
        $search = trim($search);
        $options = [];
        try {
            $query = DB::table('warehouse_locations')->where('active', true);
            if ($search !== '') {
                $query->where('code', 'ilike', '%'.$search.'%');
            }
            foreach ($query->orderBy('code')->limit(self::SEARCH_LIMIT)->get(['id', 'code']) as $row) {
                $options[(string) $row->id] = (string) $row->code;
            }
        } catch (Throwable) {
            return [];
        }

        return $options;
    }

    /**
     * Etiqueta (código) de una ubicación por su id, para que el select muestre el valor ya elegido.
     */
    private static function locationLabel(?string $locationId): ?string
    {
        if ($locationId === null || $locationId === '') {
            return null;
        }

        try {
            $code = DB::table('warehouse_locations')->where('id', $locationId)->value('code');
        } catch (Throwable) {
            return null;
        }

        return is_string($code) ? $code : null;
    }

    /**
     * Resultados de búsqueda de SKUs con stock vigente por código (server-side), etiquetados «Nombre (SKU)».
     *
     * @return array<string, string>
     */
    private static function skuSearch(string $search): array
    {
        $search = trim($search);
        $options = [];
        try {
            $query = DB::table('warehouse_location_inventory')->where('quantity', '>', 0);
            if ($search !== '') {
                $query->where('sku', 'ilike', '%'.$search.'%');
            }
            $skus = $query->orderBy('sku')->distinct()->limit(self::SEARCH_LIMIT)->pluck('sku');
        } catch (Throwable) {
            return [];
        }

        // Nombres resueltos EN LOTE para el set de resultados (un solo WHERE IN), nunca un WHERE por SKU.
        $skuList = array_values(array_map('strval', $skus->all()));
        $labels = WarehouseProductNames::labels($skuList);
        foreach ($skuList as $sku) {
            $options[$sku] = $labels[$sku] ?? $sku;
        }

        return $options;
    }

    /**
     * SKU al que apunta un código de barras escaneado, o null si no está mapeado. Tolerante a fallos.
     */
    private static function resolveSku(string $barcode): ?string
    {
        try {
            $resolved = app(QueryBus::class)->ask(new ResolveBarcode($barcode));
        } catch (Throwable) {
            return null;
        }

        return is_string($resolved) && $resolved !== '' ? $resolved : null;
    }

    private static function asString(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
