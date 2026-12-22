<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Filament\Resources;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Presentation\Filament\Concerns\PlainNavigationLabel;
use Logistics\Warehouse\Application\Command\RegisterProductBarcode\RegisterProductBarcode;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseProductBarcodeRecord;
use Logistics\Warehouse\Presentation\Filament\Concerns\WarehouseKeeperOnly;
use Logistics\Warehouse\Presentation\Filament\Resources\ProductBarcodeResource\Pages\CreateProductBarcode;
use Logistics\Warehouse\Presentation\Filament\Resources\ProductBarcodeResource\Pages\ListProductBarcodes;
use Logistics\Warehouse\Presentation\Filament\Resources\ProductBarcodeResource\Pages\ViewProductBarcode;
use Logistics\Warehouse\Presentation\Filament\Support\WarehouseNodeNames;
use Logistics\Warehouse\Presentation\Filament\Support\WarehouseProductNames;
use Throwable;

/**
 * Mapeo de código de barras de producto (GTIN/EAN/SKU) → SKU del catálogo (OLA 3.3).
 *
 * El alta y la REASIGNACIÓN de SKU (W-050) NO escriben el record directo: despachan RegisterProductBarcode
 * al CommandBus CQRS (upsert por el código; con el código existente reapunta su SKU vía ProductBarcode::
 * reassignTo), respetando el outbox. Grupo de navegación **Move goods** (uno de los 5 grupos vigentes del
 * panel: Move goods, Orders & customers, Fleet & people, Numbers, Settings).
 *
 * Alcance: {@see WarehouseKeeperOnly} (W-053). La sección la ven oficina + almacenero; reasignar un código
 * (cambia a qué producto resuelve el escaneo) lo hace solo quien puede ajustar inventario.
 *
 * Texto visible en inglés (regla 5); comentarios en español (regla 6). Sin UUID visible: el nodo y el SKU se
 * muestran y eligen por su nombre (Select buscable con datos reales); el nodo es opcional (mapeo global).
 *
 * @extends resource<WarehouseProductBarcodeRecord>
 */
final class ProductBarcodeResource extends Resource
{
    use PlainNavigationLabel;
    use WarehouseKeeperOnly;

    /** Tope de resultados por búsqueda de un select server-side (no vuelca el catálogo en memoria). */
    private const int SEARCH_LIMIT = 25;

    protected static ?string $model = WarehouseProductBarcodeRecord::class;

    protected static ?string $recordTitleAttribute = 'barcode';

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-qr-code';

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
        return 31;
    }

    public static function getModelLabel(): string
    {
        return __('Product barcode');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Product barcodes');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Barcode mapping'))
                ->schema([
                    TextInput::make('barcode')
                        ->label(__('Barcode'))
                        ->helperText(__('Product barcode as scanned (GTIN/EAN or the printed SKU).'))
                        ->required()
                        ->maxLength(128),
                    TextInput::make('sku')
                        ->label(__('SKU'))
                        ->helperText(__('Catalog SKU this barcode resolves to.'))
                        ->required()
                        ->maxLength(255),
                    Select::make('node_id')
                        ->label(__('Node'))
                        ->helperText(__('Leave empty for a catalog-wide mapping.'))
                        ->options(WarehouseNodeNames::map())
                        ->searchable()
                        ->native(false),
                ])
                ->columns(2),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Barcode mapping'))
                ->schema([
                    TextEntry::make('barcode')->label(__('Barcode')),
                    TextEntry::make('sku')->label(__('SKU')),
                    TextEntry::make('node_id')
                        ->label(__('Node'))
                        ->state(static fn (WarehouseProductBarcodeRecord $record): string => $record->node_id !== null
                            ? WarehouseNodeNames::label($record->node_id)
                            : __('All nodes (global)')),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('barcode')
                    ->label(__('Barcode'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('sku')
                    ->label(__('SKU'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('node_id')
                    ->label(__('Node'))
                    ->state(static fn (WarehouseProductBarcodeRecord $record): string => $record->node_id !== null
                        ? WarehouseNodeNames::label($record->node_id)
                        : __('All nodes (global)')),
            ])
            // Alto volumen (un catálogo entero de códigos): no consultar al pintar y acotar la paginación.
            ->deferLoading()
            ->paginationPageOptions([25, 50, 100])
            ->recordActions([
                ViewAction::make(),
                // Reasignar el SKU del código (W-050): despacha RegisterProductBarcode con el MISMO código y
                // el SKU nuevo; el handler reapunta el mapeo (ProductBarcode::reassignTo) por el bus CQRS.
                // Solo para quien puede ajustar inventario.
                Action::make('reassign')
                    ->label(__('Reassign SKU'))
                    ->icon('heroicon-o-arrows-right-left')
                    ->visible(static fn (): bool => self::canAdjustInventory())
                    ->modalHeading(__('Reassign barcode to another product'))
                    ->modalSubmitActionLabel(__('Reassign'))
                    ->fillForm(static fn (WarehouseProductBarcodeRecord $record): array => ['new_sku' => $record->sku])
                    ->schema([
                        Select::make('new_sku')
                            ->label(__('New product'))
                            ->helperText(__('The scanned barcode will resolve to this product from now on.'))
                            ->getSearchResultsUsing(static fn (string $search): array => self::skuSearch($search))
                            ->getOptionLabelUsing(static fn (?string $value): ?string => $value !== null ? WarehouseProductNames::label($value) : null)
                            ->searchable()
                            ->required()
                            ->native(false),
                    ])
                    ->action(static function (WarehouseProductBarcodeRecord $record, array $data): void {
                        if (!self::canAdjustInventory()) {
                            Notification::make()->title(__('You are not allowed to adjust inventory.'))->danger()->send();

                            return;
                        }

                        $newSku = trim(is_string($data['new_sku'] ?? null) ? $data['new_sku'] : '');
                        if ($newSku === '' || $newSku === $record->sku) {
                            Notification::make()->title(__('No change'))->body(__('Pick a different product to reassign.'))->warning()->send();

                            return;
                        }

                        app(CommandBus::class)->dispatch(new RegisterProductBarcode(
                            barcode: (string) $record->barcode,
                            sku: $newSku,
                            nodeId: $record->node_id,
                        ));

                        Notification::make()
                            ->title(__('Barcode reassigned'))
                            ->body(__('Now resolves to :product', ['product' => WarehouseProductNames::label($newSku)]))
                            ->success()
                            ->send();
                    }),
            ])
            ->emptyStateHeading(__('No barcodes yet'))
            ->emptyStateDescription(__('Barcodes link a scannable code to a product by SKU. Add them so staff can scan products in the warehouse.'))
            ->emptyStateIcon('heroicon-o-qr-code');
    }

    /**
     * Resultados de búsqueda de SKUs del catálogo por SKU o nombre (server-side, tolerante), etiquetados
     * «Nombre (SKU)». Lee commerce_products (cruce de solo lectura, sin acoplar el package catálogo); si no
     * está disponible cae a los SKUs con stock del WMS. Nunca vuelca el catálogo entero en memoria.
     *
     * @return array<string, string>
     */
    private static function skuSearch(string $search): array
    {
        $search = trim($search);
        $options = [];

        try {
            $query = DB::table('commerce_products');
            if ($search !== '') {
                $query->where(static function (Builder $w) use ($search): void {
                    $w->where('canonical_sku', 'ilike', '%'.$search.'%')
                        ->orWhere('name', 'ilike', '%'.$search.'%');
                });
            }
            foreach ($query->orderBy('name')->limit(self::SEARCH_LIMIT)->get(['canonical_sku', 'name']) as $row) {
                $sku = (string) $row->canonical_sku;
                $name = is_string($row->name) ? trim($row->name) : '';
                $options[$sku] = $name !== '' ? "{$name} ({$sku})" : $sku;
            }
        } catch (Throwable) {
            $options = [];
        }

        if ($options !== []) {
            return $options;
        }

        // Respaldo: SKUs con stock vigente en el WMS, etiquetados por el resolvedor de nombres.
        try {
            $fallback = DB::table('warehouse_location_inventory')->where('quantity', '>', 0);
            if ($search !== '') {
                $fallback->where('sku', 'ilike', '%'.$search.'%');
            }
            // Nombres resueltos EN LOTE para el set de respaldo (un solo WHERE IN), nunca un WHERE por SKU.
            $skuList = array_values(array_map('strval', $fallback->orderBy('sku')->distinct()->limit(self::SEARCH_LIMIT)->pluck('sku')->all()));
            $labels = WarehouseProductNames::labels($skuList);
            foreach ($skuList as $sku) {
                $options[$sku] = $labels[$sku] ?? $sku;
            }
        } catch (Throwable) {
            return [];
        }

        return $options;
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListProductBarcodes::route('/'),
            'create' => CreateProductBarcode::route('/create'),
            'view' => ViewProductBarcode::route('/{record}'),
        ];
    }
}
