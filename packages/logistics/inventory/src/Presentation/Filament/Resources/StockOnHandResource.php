<?php

declare(strict_types=1);

namespace Logistics\Inventory\Presentation\Filament\Resources;

use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Logistics\Inventory\Infrastructure\Persistence\Eloquent\Model\InventoryLotRecord;
use Logistics\Inventory\Presentation\Filament\Resources\StockOnHandResource\Pages\ListStockOnHand;
use Logistics\Inventory\Presentation\Filament\Resources\StockOnHandResource\Pages\ViewStockLot;
use Logistics\Inventory\Presentation\Filament\Support\InventoryProductNames;
use Logistics\Shared\Infrastructure\Cache\NameCache;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Logistics\Shared\Presentation\Filament\Concerns\PlainNavigationLabel;

/**
 * Cockpit de stock on-hand por almacén, con filtro por DUEÑO (propio de Dismac vs. consignación de seller).
 *
 * Es un tablero de lectura: el stock NO se crea ni edita por CRUD desde el admin (eso lo hacen los
 * comandos de dominio / la recepción de inbound). Por eso el Resource solo expone listar y ver.
 *
 * Grupo de navegación: **Operations** (es operación de almacén). Se respeta la regla de los 5 grupos
 * fijos del admin (Operations, Fleet, Network, Commerce, Administration): NO se crea un grupo "Inventory".
 *
 * Texto visible en inglés (regla 5); comentarios en español (regla 6). Sin UUID visible: el id del lote,
 * el almacén y el dueño se muestran por su nombre legible (resuelto en lote, read-only, cross-context).
 */
final class StockOnHandResource extends Resource
{
    use OfficeOnly;
    use PlainNavigationLabel;

    /**
     * Vida del caché de los mapas de nombres (segundos).
     *
     * Antes estos mapas se memoizaban en propiedades estáticas ("por request"), pero bajo Octane el
     * worker vive entre requests y esa estática serviría nombres viejos indefinidamente además de
     * crecer en memoria; el caché con TTL se refresca solo (staleness ≤60s, aceptable para nombres).
     */
    protected static ?string $model = InventoryLotRecord::class;

    protected static ?string $recordTitleAttribute = 'sku';

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-squares-2x2';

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
        return 20;
    }

    public static function getModelLabel(): string
    {
        return __('Stock lot');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Stock on hand');
    }

    /**
     * Vista de detalle (solo lectura) de un lote.
     */
    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Stock lot'))
                ->schema([
                    TextEntry::make('product')
                        ->label(__('Product'))
                        ->state(static fn (InventoryLotRecord $record): string => InventoryProductNames::label($record->sku)),
                    TextEntry::make('sku')->label(__('SKU')),
                    TextEntry::make('warehouse_id')
                        ->label(__('Warehouse'))
                        ->formatStateUsing(static fn (string $state): string => self::warehouseLabel($state)),
                    TextEntry::make('fulfillment_mode')
                        ->label(__('Fulfillment mode'))
                        ->badge()
                        ->color(static fn (string $state): string => self::modeColor($state))
                        ->formatStateUsing(static fn (string $state): string => self::modeLabel($state)),
                    TextEntry::make('owner_party_id')
                        ->label(__('Owner'))
                        ->formatStateUsing(static fn (?string $state): string => self::ownerLabel($state)),
                    TextEntry::make('seller_sku_ref')
                        ->label(__('Seller SKU'))
                        ->placeholder('—'),
                ])
                ->columns(2),
            Section::make(__('Quantities'))
                ->schema([
                    TextEntry::make('available_quantity')->label(__('Available')),
                    TextEntry::make('reserved_quantity')->label(__('Reserved')),
                    TextEntry::make('on_hand')
                        ->label(__('On hand'))
                        ->state(static fn (InventoryLotRecord $record): int => $record->available_quantity + $record->reserved_quantity),
                    TextEntry::make('unit_cost_cents')
                        ->label(__('Unit cost'))
                        ->formatStateUsing(static fn (int | string $state, InventoryLotRecord $record): string => number_format(((int) $state) / 100, 2).' '.$record->currency),
                    TextEntry::make('received_at')->label(__('Received at'))->dateTime(),
                    // Vencimiento (FEFO): lo que vence primero sale primero. Null = sin vencimiento.
                    TextEntry::make('expires_at')->label(__('Expires at'))->dateTime()->placeholder('—'),
                    TextEntry::make('goods_receipt_ref')->label(__('Goods receipt'))->placeholder('—'),
                ])
                ->columns(3),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                // Producto legible «Nombre (SKU)». La columna se apoya en el atributo `sku`, de modo que la
                // búsqueda y el orden operan en SQL sobre `sku` (no sobre el nombre resuelto en memoria).
                TextColumn::make('sku')
                    ->label(__('Product'))
                    ->formatStateUsing(static fn (string $state): string => InventoryProductNames::label($state))
                    ->searchable()
                    ->sortable()
                    ->wrap(),
                TextColumn::make('warehouse_id')
                    ->label(__('Warehouse'))
                    ->formatStateUsing(static fn (string $state): string => self::warehouseLabel($state)),
                TextColumn::make('owner_party_id')
                    ->label(__('Owner'))
                    ->formatStateUsing(static fn (?string $state): string => self::ownerLabel($state)),
                TextColumn::make('fulfillment_mode')
                    ->label(__('Fulfillment mode'))
                    ->badge()
                    ->color(static fn (string $state): string => self::modeColor($state))
                    ->formatStateUsing(static fn (string $state): string => self::modeLabel($state)),
                TextColumn::make('available_quantity')
                    ->label(__('Available'))
                    ->numeric()
                    ->sortable(),
                TextColumn::make('reserved_quantity')
                    ->label(__('Reserved'))
                    ->numeric()
                    ->sortable(),
                TextColumn::make('on_hand')
                    ->label(__('On hand'))
                    ->state(static fn (InventoryLotRecord $record): int => $record->available_quantity + $record->reserved_quantity),
                TextColumn::make('unit_cost_cents')
                    ->label(__('Unit cost'))
                    ->formatStateUsing(static fn (int | string $state, InventoryLotRecord $record): string => number_format(((int) $state) / 100, 2).' '.$record->currency)
                    ->toggleable(),
                TextColumn::make('received_at')
                    ->label(__('Received at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),
                // Vencimiento (FEFO): oculto por defecto, se activa desde el selector de columnas.
                TextColumn::make('expires_at')
                    ->label(__('Expires at'))
                    ->dateTime()
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                // Filtro por ALMACÉN por nombre (nunca UUID): opciones reales desde network_nodes.
                SelectFilter::make('warehouse_id')
                    ->label(__('Warehouse'))
                    ->options(static fn (): array => self::warehouseNames())
                    ->searchable()
                    ->native(false),
                // Filtro por dueño: propio de Dismac vs. consignación de seller.
                SelectFilter::make('owner')
                    ->label(__('Owner'))
                    ->options([
                        'owned' => __('Dismac (owned)'),
                        'seller' => __('Seller-owned'),
                    ])
                    ->query(static function (Builder $query, array $data): Builder {
                        /** @var Builder<InventoryLotRecord> $query */
                        $value = $data['value'] ?? null;
                        if ($value === 'owned') {
                            return $query->whereNull('owner_party_id');
                        }
                        if ($value === 'seller') {
                            return $query->whereNotNull('owner_party_id');
                        }

                        return $query;
                    })
                    ->native(false),
                // Filtro detallado por modo de fulfillment.
                SelectFilter::make('fulfillment_mode')
                    ->label(__('Fulfillment mode'))
                    ->options([
                        'owned' => __('Owned (retail)'),
                        'fbd' => __('Fulfilled by Dismac'),
                        'dropship' => __('Dropship'),
                    ])
                    ->native(false),
            ])
            // Alto volumen (stock por lote×nodo×producto): no consultar al pintar y acotar la paginación.
            ->deferLoading()
            ->paginationPageOptions([25, 50, 100])
            ->emptyStateHeading(__('No stock to show'))
            ->emptyStateDescription(__('This board shows stock on hand per warehouse. Rows appear once goods are received into a warehouse.'))
            ->emptyStateIcon('heroicon-o-squares-2x2')
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListStockOnHand::route('/'),
            'view' => ViewStockLot::route('/{record}'),
        ];
    }

    /**
     * Nombre legible del almacén (node de network), resuelto en lote y cacheado por request para evitar
     * N+1. Degrada a un id corto si la tabla no existe o el nodo no está.
     */
    private static function warehouseLabel(string $id): string
    {
        return self::warehouseNames()[$id] ?? __('Unknown warehouse');
    }

    /**
     * Mapa id→nombre de los almacenes (network_nodes), resuelto en lote y cacheado con TTL corto.
     *
     * @return array<string, string>
     */
    private static function warehouseNames(): array
    {
        return app(NameCache::class)->remember(
            'admin:stock-warehouse-names',
            static fn (): array => self::loadNames('network_nodes', 'name'),
        );
    }

    /**
     * Nombre legible del dueño: "Dismac (owned)" si es propio, o el nombre legal del seller si es
     * consignación. Resuelto en lote y cacheado con TTL corto.
     */
    private static function ownerLabel(?string $ownerPartyId): string
    {
        if ($ownerPartyId === null || $ownerPartyId === '') {
            return __('Dismac (owned)');
        }

        return self::sellerNames([$ownerPartyId])[$ownerPartyId] ?? __('Unknown seller');
    }

    /**
     * Razón social de un LOTE de sellers por id (el set de dueños visible en la página), resuelta con un
     * único WHERE IN de los que falten en caché — nunca un full-scan de la tabla `sellers`. Cada nombre se
     * cachea por id con TTL corto; degrada a "Unknown seller" por fila si la tabla no existe o el id no está.
     *
     * @param  list<string>          $ids
     * @return array<string, string>
     */
    private static function sellerNames(array $ids): array
    {
        $wanted = [];
        foreach ($ids as $id) {
            $id = trim($id);
            if ($id !== '') {
                $wanted[$id] = true;
            }
        }
        if ($wanted === []) {
            return [];
        }

        $cache = app(NameCache::class);

        $names = [];
        $missing = [];
        foreach (array_keys($wanted) as $id) {
            $cached = $cache->cachedString('admin:seller-name:'.$id);
            if ($cached !== null) {
                $names[$id] = $cached;
            } else {
                $missing[] = $id;
            }
        }

        if ($missing !== []) {
            $resolved = self::loadNamesIn('sellers', 'legal_name', $missing);
            foreach ($missing as $id) {
                // Cachea también el "no encontrado" (cadena vacía) para no reconsultar en cada render.
                $name = $resolved[$id] ?? '';
                $cache->putString('admin:seller-name:'.$id, $name);
                $names[$id] = $name;
            }
        }

        $out = [];
        foreach (array_keys($wanted) as $id) {
            if (($names[$id] ?? '') !== '') {
                $out[$id] = $names[$id];
            }
        }

        return $out;
    }

    /**
     * Carga read-only un mapa COMPLETO id → etiqueta de otra tabla (cross-context, sin acople composer). Se
     * usa solo para catálogos acotados que la UI necesita enteros (p. ej. las opciones del filtro de
     * almacén). Degrada a mapa vacío si la tabla no existe (el contexto se mantiene autónomo).
     *
     * @return array<string, string>
     */
    private static function loadNames(string $table, string $labelColumn): array
    {
        $map = [];
        try {
            foreach (DB::table($table)->get(['id', $labelColumn]) as $row) {
                $map[(string) $row->id] = (string) $row->{$labelColumn};
            }
        } catch (\Throwable) {
            return [];
        }

        return $map;
    }

    /**
     * Carga read-only, EN LOTE (WHERE IN del set pedido), el mapa id → etiqueta de otra tabla. Base del
     * resolvedor de sellers por página: nunca trae la tabla entera. Degrada a mapa vacío si la tabla no
     * existe o la comparación de ids falla (p. ej. forma no-UUID contra columna uuid).
     *
     * @param  list<string>          $ids
     * @return array<string, string>
     */
    private static function loadNamesIn(string $table, string $labelColumn, array $ids): array
    {
        $map = [];
        try {
            foreach (DB::table($table)->whereIn('id', $ids)->get(['id', $labelColumn]) as $row) {
                $map[(string) $row->id] = (string) $row->{$labelColumn};
            }
        } catch (\Throwable) {
            return [];
        }

        return $map;
    }

    private static function modeColor(string $mode): string
    {
        return match ($mode) {
            'owned' => 'gray',
            'fbd' => 'success',
            'dropship' => 'info',
            default => 'gray',
        };
    }

    private static function modeLabel(string $mode): string
    {
        return match ($mode) {
            'owned' => __('Owned (retail)'),
            'fbd' => __('Fulfilled by Dismac'),
            'dropship' => __('Dropship'),
            default => $mode,
        };
    }
}
