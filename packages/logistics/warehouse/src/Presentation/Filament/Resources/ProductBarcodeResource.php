<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Filament\Resources;

use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Logistics\Shared\Presentation\Filament\Concerns\PlainNavigationLabel;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseProductBarcodeRecord;
use Logistics\Warehouse\Presentation\Filament\Resources\ProductBarcodeResource\Pages\CreateProductBarcode;
use Logistics\Warehouse\Presentation\Filament\Resources\ProductBarcodeResource\Pages\ListProductBarcodes;
use Logistics\Warehouse\Presentation\Filament\Resources\ProductBarcodeResource\Pages\ViewProductBarcode;
use Logistics\Warehouse\Presentation\Filament\Support\WarehouseNodeNames;

/**
 * Mapeo de código de barras de producto (GTIN/EAN/SKU) → SKU del catálogo (OLA 3.3).
 *
 * El alta NO escribe el record directo: despacha RegisterProductBarcode al CommandBus CQRS (upsert por el
 * código, respeta el outbox). Grupo de navegación Network (regla de los 5 grupos fijos).
 *
 * Texto visible en inglés (regla 5); comentarios en español (regla 6). Sin UUID visible: el nodo se muestra
 * y se elige por su nombre (Select buscable con datos reales); opcional (mapeo global).
 *
 * @extends resource<WarehouseProductBarcodeRecord>
 */
final class ProductBarcodeResource extends Resource
{
    use OfficeOnly;
    use PlainNavigationLabel;

    protected static ?string $model = WarehouseProductBarcodeRecord::class;

    protected static ?string $recordTitleAttribute = 'barcode';

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-qr-code';

    public static function getNavigationGroup(): string
    {
        return __('Network');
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
            ]);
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
