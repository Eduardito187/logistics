<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Concerns\TuckedUnderHub;
use App\Support\Cockpit\StockReconciliationBoard;
use BackedEnum;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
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
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Logistics\Warehouse\Presentation\Filament\Support\WarehouseNodeNames;

/**
 * Reconciliación físico↔lógico de stock (OLA II, F10.2): por nodo, cruza el stock FÍSICO por ubicación del
 * WMS con el stock LÓGICO con dueño/ATP del inventario y resalta las diferencias por SKU. SOLO lectura,
 * alcance de oficina. Los datos los compone `StockReconciliationBoard` por el QueryBus (sin acoplar tablas).
 *
 * El selector de nodo y la tira de resumen siguen en la vista (no son una lista); el detalle por SKU, que
 * antes era una tabla HTML armada a mano, ahora es una TABLA nativa de Filament (orden y búsqueda reales).
 * Texto visible en inglés; el producto se muestra por SKU (nunca UUID).
 */
final class StockReconciliation extends Page implements HasActions, HasForms, HasTable
{
    use TuckedUnderHub;
    use InteractsWithActions;
    use InteractsWithForms;
    use InteractsWithTable;
    use OfficeOnly;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-scale';

    protected static ?int $navigationSort = 33;

    protected string $view = 'filament.pages.stock-reconciliation';

    /** Nodo (almacén) seleccionado; null = aún sin elegir. */
    public ?string $nodeId = null;

    // Fuera del menú: su hogar es el hub «Numbers» (NumbersHub), que lo ofrece como tarjeta. No es un
    // ítem suelto del menú (declutter Ola 1); sigue alcanzable desde el hub y por URL directa.
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getNavigationGroup(): string
    {
        return __('Numbers');
    }

    public static function getNavigationLabel(): string
    {
        return __('Stock reconciliation');
    }

    public function getTitle(): string
    {
        return __('Stock reconciliation');
    }

    public function getHeading(): string
    {
        return __('Stock reconciliation');
    }

    public function getSubheading(): string
    {
        return __('Physical stock located in the WMS versus logical on-hand in inventory, by node.');
    }

    /**
     * Opciones de nodo por nombre (sin UUID visible). Tolerante: vacío si el WMS no responde.
     *
     * @return array<string, string>
     */
    public function nodeOptions(): array
    {
        try {
            return WarehouseNodeNames::map();
        } catch (\Throwable) {
            return [];
        }
    }

    /** Nombre legible del nodo seleccionado (para el encabezado). */
    public function selectedNodeLabel(): ?string
    {
        if ($this->nodeId === null || $this->nodeId === '') {
            return null;
        }

        try {
            return WarehouseNodeNames::label($this->nodeId);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Reconciliación del nodo seleccionado (filas + resumen), compuesta por el read-service.
     *
     * @return array{rows: list<array<string, mixed>>, summary: array<string, int>, has_node: bool}
     */
    #[Computed]
    public function board(): array
    {
        return app(StockReconciliationBoard::class)->overview($this->nodeId);
    }

    /**
     * Tabla del detalle por SKU (datos a medida): toma las filas que ya compuso el read-service para el nodo
     * elegido y aplica búsqueda, orden y paginación en memoria. Clave estable por SKU.
     */
    public function table(Table $table): Table
    {
        return $table
            ->records(fn (int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator => $this->reconciliationRecords($page, $recordsPerPage, $search, $sortColumn, $sortDirection))
            ->columns([
                TextColumn::make('sku')
                    ->label(__('SKU'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('logical')
                    ->label(__('Logical'))
                    ->numeric()
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('physical')
                    ->label(__('Physical'))
                    ->numeric()
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('delta')
                    ->label(__('Delta'))
                    ->alignEnd()
                    ->sortable()
                    ->formatStateUsing(static fn (mixed $state): string => ((int) $state > 0 ? '+' : '').number_format((int) $state))
                    ->color(static fn (mixed $state): string => match (true) {
                        (int) $state > 0 => 'warning',
                        (int) $state < 0 => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (mixed $state): string => $this->statusLabel((string) $state))
                    ->color(static fn (mixed $state, array $record): string => match ((string) ($record['tone'] ?? '')) {
                        'positive' => 'success',
                        'warning' => 'warning',
                        'danger' => 'danger',
                        'agent' => 'info',
                        default => 'gray',
                    }),
            ])
            ->defaultSort('sku', 'asc')
            ->paginated([25, 50, 100])
            ->emptyStateHeading(fn (): string => $this->board()['has_node']
                ? __('No stock on either side for this node.')
                : __('Choose a node to reconcile its physical and logical stock.'))
            ->emptyStateIcon('heroicon-o-scale');
    }

    /**
     * Resuelve la página pedida por la tabla sobre las filas ya compuestas para el nodo. Búsqueda por SKU,
     * orden y paginación en memoria.
     *
     * @return LengthAwarePaginator<string, array<string, mixed>>
     */
    private function reconciliationRecords(int $page, int $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection): LengthAwarePaginator
    {
        $all = Collection::make($this->board()['rows']);

        $term = trim((string) $search);
        if ($term !== '') {
            $needle = mb_strtolower($term);
            $all = $all->filter(static fn (array $row): bool => str_contains(mb_strtolower((string) ($row['sku'] ?? '')), $needle))->values();
        }

        $column = in_array($sortColumn, ['sku', 'logical', 'physical', 'delta'], true) ? $sortColumn : null;
        if ($column !== null) {
            $all = $all->sortBy($column, SORT_REGULAR, $sortDirection === 'desc')->values();
        }

        $total = $all->count();

        $records = [];
        foreach ($all->forPage($page, $recordsPerPage) as $row) {
            $records['sku:'.hash('sha256', (string) ($row['sku'] ?? ''))] = $row;
        }

        return new LengthAwarePaginator($records, $total, $recordsPerPage, $page);
    }

    /** Etiqueta legible del estado de reconciliación. */
    private function statusLabel(string $status): string
    {
        return match ($status) {
            'match' => __('Matches'),
            'over' => __('Over (physical > logical)'),
            'short' => __('Short (physical < logical)'),
            'missing_physical' => __('Not located'),
            'missing_logical' => __('No logical lot'),
            default => $status,
        };
    }
}
