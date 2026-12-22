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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Warehouse\Application\Command\ConfirmPick\ConfirmPick;
use Logistics\Warehouse\Application\Command\ReleasePickReservation\ReleasePickReservation;
use Logistics\Warehouse\Application\Command\ReservePick\ReservePick;
use Logistics\Warehouse\Application\Query\GetPickPlanForSku\GetPickPlanForSku;
use Logistics\Warehouse\Application\ReadModel\PickLocationView;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Presentation\Filament\Concerns\WarehouseKeeperOnly;
use Logistics\Warehouse\Presentation\Filament\Support\WarehouseNodeNames;
use Logistics\Warehouse\Presentation\Filament\Support\WarehouseProductNames;
use Throwable;

/**
 * Página "Picking worklist" (grupo «Move goods», 3.2): elegido un SKU (y, opcional, un nodo), muestra el plan
 * de picking FEFO (GetPickPlanForSku) como una TABLA NATIVA de Filament —de qué ubicaciones recoger, con lo
 * disponible, lo reservado y el vencimiento— y ofrece por fila las acciones Reserve / Confirm / Release que
 * despachan los comandos CQRS. El SKU y el nodo se eligen por una acción de cabecera (selects buscables con
 * datos reales, búsqueda server-side).
 *
 * Alcance: {@see WarehouseKeeperOnly} (W-053). La sección la ven oficina + almacenero; mover reservas
 * (reservar/confirmar/liberar) lo hace solo quien puede ajustar inventario.
 *
 * Texto visible en inglés (regla 5); comentarios en español (regla 6). Producto SIEMPRE «Nombre (SKU)» y nodo
 * por nombre; nunca UUID a la vista.
 */
final class PickingWorklist extends Page implements HasActions, HasForms, HasTable
{
    use TuckedUnderHub;
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;
    use WarehouseKeeperOnly;

    /** Tope de resultados por búsqueda de un select server-side (no vuelca el maestro completo en memoria). */
    private const int SEARCH_LIMIT = 25;

    /** Tope de ubicaciones del plan de picking leídas de una vez. */
    private const int PLAN_LIMIT = 200;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-queue-list';

    protected string $view = 'logistics-warehouse::filament.pages.picking-worklist';

    /** SKU elegido para armar el plan; null = aún sin elegir. Se muestra «Nombre (SKU)», nunca UUID. */
    public ?string $sku = null;

    /** Nodo opcional al que se acota el plan; null = todos. Se muestra por nombre. */
    public ?string $nodeId = null;

    // Tucado: se alcanza desde el hub de sección WarehouseHub, no desde el menú global (lo cablea el coordinador).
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
        return 30;
    }

    public static function getNavigationLabel(): string
    {
        return __('Picking worklist');
    }

    public function getTitle(): string
    {
        return __('Picking worklist');
    }

    /** Etiqueta del producto elegido para el encabezado, o null si todavía no hay SKU. */
    public function selectedProductLabel(): ?string
    {
        return $this->sku !== null && $this->sku !== '' ? WarehouseProductNames::label($this->sku) : null;
    }

    /** Nombre del nodo elegido para el encabezado, o texto neutro si es "todos". */
    public function selectedNodeLabel(): string
    {
        return $this->nodeId !== null && $this->nodeId !== ''
            ? WarehouseNodeNames::label($this->nodeId)
            : __('All nodes');
    }

    /**
     * Acción de cabecera "Choose product": elige el SKU (buscable por nombre/SKU) y, opcional, el nodo.
     *
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('chooseProduct')
                ->label(__('Choose product'))
                ->icon('heroicon-o-magnifying-glass')
                ->modalHeading(__('Pick a product'))
                ->modalSubmitActionLabel(__('Show plan'))
                ->fillForm(fn (): array => ['sku' => $this->sku, 'node_id' => $this->nodeId])
                ->schema([
                    Select::make('sku')
                        ->label(__('Product'))
                        ->helperText(__('Search the product to pick by name or SKU.'))
                        ->getSearchResultsUsing(static fn (string $search): array => self::skuSearch($search))
                        ->getOptionLabelUsing(static fn (?string $value): ?string => $value !== null ? WarehouseProductNames::label($value) : null)
                        ->searchable()
                        ->required()
                        ->native(false),
                    Select::make('node_id')
                        ->label(__('Node'))
                        ->placeholder(__('All nodes'))
                        ->options(fn (): array => WarehouseNodeNames::map())
                        ->searchable()
                        ->native(false),
                ])
                ->action(function (array $data): void {
                    $sku = trim(self::asString($data['sku'] ?? ''));
                    $node = trim(self::asString($data['node_id'] ?? ''));
                    $this->sku = $sku !== '' ? $sku : null;
                    $this->nodeId = $node !== '' ? $node : null;
                }),
        ];
    }

    /**
     * Tabla nativa del plan de picking FEFO (datos a medida de GetPickPlanForSku): ubicación, producto
     * «Nombre (SKU)», disponible, reservado y vencimiento. Búsqueda por código, orden y paginación en memoria;
     * acciones por fila Reserve / Confirm / Release.
     */
    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator => $this->planRecords($page, $recordsPerPage, $search, $sortColumn, $sortDirection))
            ->columns([
                TextColumn::make('code')
                    ->label(__('Location'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('product')
                    ->label(__('Product'))
                    ->wrap(),
                TextColumn::make('lot')
                    ->label(__('Lot'))
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('available')
                    ->label(__('Available'))
                    ->numeric()
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('reserved')
                    ->label(__('Reserved'))
                    ->numeric()
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('expires_at')
                    ->label(__('Expires at'))
                    ->placeholder('—')
                    ->sortable(),
            ])
            ->defaultSort('expires_at', 'asc')
            ->paginated([25, 50, 100])
            ->recordActions([
                $this->reserveAction(),
                $this->confirmAction(),
                $this->releaseAction(),
            ])
            ->emptyStateHeading(fn (): string => $this->sku === null
                ? __('Choose a product to build its picking plan.')
                : __('No pickable stock for this product.'))
            ->emptyStateIcon('heroicon-o-queue-list');
    }

    /** Acción por fila: reservar cantidad disponible en esa ubicación. */
    private function reserveAction(): Action
    {
        return Action::make('reserve')
            ->label(__('Reserve'))
            ->icon('heroicon-o-lock-closed')
            ->color('warning')
            ->visible(fn (array $record): bool => self::canAdjustInventory() && (int) ($record['available'] ?? 0) > 0)
            ->modalHeading(__('Reserve stock'))
            ->modalSubmitActionLabel(__('Reserve'))
            ->fillForm(fn (array $record): array => ['quantity' => (int) ($record['available'] ?? 1)])
            ->schema([
                TextInput::make('quantity')
                    ->label(__('Quantity'))
                    ->numeric()
                    ->minValue(1)
                    ->required(),
            ])
            ->action(function (array $data, array $record): void {
                $this->dispatchPick('reserve', $record, (int) ($data['quantity'] ?? 0));
            });
    }

    /** Acción por fila: confirmar el pick (la mercadería deja el estante). */
    private function confirmAction(): Action
    {
        return Action::make('confirm')
            ->label(__('Confirm'))
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->visible(fn (array $record): bool => self::canAdjustInventory() && (int) ($record['reserved'] ?? 0) > 0)
            ->modalHeading(__('Confirm pick'))
            ->modalSubmitActionLabel(__('Confirm'))
            ->fillForm(fn (array $record): array => ['quantity' => (int) ($record['reserved'] ?? 1)])
            ->schema([
                TextInput::make('quantity')
                    ->label(__('Quantity'))
                    ->numeric()
                    ->minValue(1)
                    ->required(),
            ])
            ->action(function (array $data, array $record): void {
                $this->dispatchPick('confirm', $record, (int) ($data['quantity'] ?? 0));
            });
    }

    /** Acción por fila: liberar una reserva sin confirmar (vuelve a estar disponible). */
    private function releaseAction(): Action
    {
        return Action::make('release')
            ->label(__('Release'))
            ->icon('heroicon-o-lock-open')
            ->color('gray')
            ->visible(fn (array $record): bool => self::canAdjustInventory() && (int) ($record['reserved'] ?? 0) > 0)
            ->modalHeading(__('Release reservation'))
            ->modalSubmitActionLabel(__('Release'))
            ->fillForm(fn (array $record): array => ['quantity' => (int) ($record['reserved'] ?? 1)])
            ->schema([
                TextInput::make('quantity')
                    ->label(__('Quantity'))
                    ->numeric()
                    ->minValue(1)
                    ->required(),
            ])
            ->action(function (array $data, array $record): void {
                $this->dispatchPick('release', $record, (int) ($data['quantity'] ?? 0));
            });
    }

    /**
     * Despacha el comando de pick correspondiente (modo legado: mueve el contador agregado por ubicación+SKU),
     * firmado por el usuario autenticado, y notifica el resultado. Tolerante a fallos.
     *
     * @param array<string, mixed> $record
     */
    private function dispatchPick(string $kind, array $record, int $quantity): void
    {
        if (!self::canAdjustInventory()) {
            Notification::make()->title(__('You are not allowed to adjust inventory.'))->danger()->send();

            return;
        }

        $locationId = trim(self::asString($record['location_id'] ?? ''));
        $sku = trim(self::asString($record['sku'] ?? ''));
        if ($locationId === '' || $sku === '' || $quantity < 1) {
            Notification::make()->title(__('Enter a quantity of at least 1.'))->warning()->send();

            return;
        }

        $actor = self::currentActor();

        try {
            $command = match ($kind) {
                'reserve' => new ReservePick(locationId: $locationId, sku: $sku, quantity: $quantity, actorId: $actor, actorType: 'user'),
                'confirm' => new ConfirmPick(locationId: $locationId, sku: $sku, quantity: $quantity, actorId: $actor, actorType: 'user'),
                default => new ReleasePickReservation(locationId: $locationId, sku: $sku, quantity: $quantity, actorId: $actor, actorType: 'user'),
            };
            app(CommandBus::class)->dispatch($command);
        } catch (WarehouseException $e) {
            Notification::make()->title(__('Pick action failed'))->body($e->getMessage())->danger()->send();

            return;
        } catch (Throwable) {
            Notification::make()->title(__('Pick action failed'))->danger()->send();

            return;
        }

        $title = match ($kind) {
            'reserve' => __('Stock reserved'),
            'confirm' => __('Pick confirmed'),
            default => __('Reservation released'),
        };

        Notification::make()
            ->title($title)
            ->body(__(':quantity units of :product', ['quantity' => $quantity, 'product' => WarehouseProductNames::label($sku)]))
            ->success()
            ->send();
    }

    /**
     * Resuelve la página pedida por la tabla sobre el plan de picking ya compuesto. Búsqueda por código de
     * ubicación, orden y paginación en memoria. Clave estable por ubicación + lote + serie.
     *
     * @return LengthAwarePaginator<string, array<string, mixed>>
     */
    private function planRecords(int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator
    {
        $all = Collection::make($this->planRows());

        $term = trim((string) $search);
        if ($term !== '') {
            $needle = mb_strtolower($term);
            $all = $all->filter(static fn (array $row): bool => str_contains(mb_strtolower((string) ($row['code'] ?? '')), $needle))->values();
        }

        $column = in_array($sortColumn, ['code', 'available', 'reserved', 'expires_at'], true) ? $sortColumn : 'expires_at';
        $all = $all->sortBy($column, SORT_REGULAR, ($sortDirection ?? 'asc') === 'desc')->values();

        $total = $all->count();

        /** @var array<string, array<string, mixed>> $records */
        $records = [];
        foreach ($all->forPage($page, $recordsPerPage) as $row) {
            $key = (string) ($row['location_id'] ?? '').'|'.(string) ($row['lot'] ?? '').'|'.(string) ($row['serial'] ?? '');
            $records['pick:'.hash('sha256', $key)] = $row;
        }

        return new LengthAwarePaginator($records, $total, $recordsPerPage, $page);
    }

    /**
     * Plan de picking FEFO del SKU elegido en forma de fila (producto «Nombre (SKU)», ubicación, disponible,
     * reservado, vencimiento), memoizado por request. Vacío si no hay SKU. Tolerante a fallos de lectura.
     *
     * @return list<array{location_id: string, code: string, sku: string, product: string, lot: ?string, serial: ?string, available: int, reserved: int, expires_at: ?string}>
     */
    #[Computed]
    public function planRows(): array
    {
        $sku = $this->sku !== null ? trim($this->sku) : '';
        if ($sku === '') {
            return [];
        }

        try {
            /** @var list<PickLocationView> $views */
            $views = app(QueryBus::class)->ask(new GetPickPlanForSku(
                sku: $sku,
                nodeId: $this->nodeId !== null && $this->nodeId !== '' ? $this->nodeId : null,
                limit: self::PLAN_LIMIT,
            ));
        } catch (Throwable) {
            return [];
        }

        // Nombres resueltos EN LOTE para los SKUs del plan (un solo WHERE IN), nunca un WHERE por fila.
        $labels = WarehouseProductNames::labels(array_values(array_map(
            static fn (PickLocationView $view): string => $view->sku,
            $views,
        )));

        $rows = [];
        foreach ($views as $view) {
            $rows[] = [
                'location_id' => $view->locationId,
                'code' => $view->code,
                'sku' => $view->sku,
                'product' => $labels[$view->sku] ?? $view->sku,
                'lot' => $view->lot,
                'serial' => $view->serial,
                'available' => $view->available,
                'reserved' => $view->reserved,
                'expires_at' => $view->expiresAt,
            ];
        }

        return $rows;
    }

    /**
     * Identificador del usuario autenticado para auditar la acción de pick, o null si no hay sesión.
     */
    private static function currentActor(): ?string
    {
        $id = Auth::id();

        return $id !== null ? (string) $id : null;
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

    private static function asString(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
