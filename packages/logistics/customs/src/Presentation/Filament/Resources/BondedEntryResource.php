<?php

declare(strict_types=1);

namespace Logistics\Customs\Presentation\Filament\Resources;

use Commerce\Catalog\Application\Query\GetProductBySku\GetProductBySku;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;
use Logistics\Customs\Application\Command\AttachCustomsDocument\AttachCustomsDocument;
use Logistics\Customs\Application\Command\CancelBondedEntry\CancelBondedEntry;
use Logistics\Customs\Application\Command\NationalizeBondedEntry\NationalizeBondedEntry;
use Logistics\Customs\Infrastructure\Persistence\Eloquent\Model\BondedEntryRecord;
use Logistics\Customs\Presentation\Filament\Resources\BondedEntryResource\Pages\CreateBondedEntry;
use Logistics\Customs\Presentation\Filament\Resources\BondedEntryResource\Pages\ListBondedEntries;
use Logistics\Customs\Presentation\Filament\Resources\BondedEntryResource\Pages\ViewBondedEntry;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Logistics\Shared\Presentation\Filament\Concerns\PlainNavigationLabel;

/**
 * Admin de entradas en depósito transitorio aduanero. Filament se apoya en BondedEntryRecord como
 * proyección de lectura; TODA mutación (registrar, adjuntar documento, nacionalizar, anular) se hace por
 * el CommandBus CQRS.
 *
 * Sin UUID visible: la entrada se identifica por su referencia humana (`BOND-000123`), el nodo de
 * depósito y el almacén destino se eligen por select buscable por nombre, y las líneas muestran nombre +
 * SKU del producto (nunca "bulto").
 */
final class BondedEntryResource extends Resource
{
    use OfficeOnly;
    use PlainNavigationLabel;

    protected static ?string $model = BondedEntryRecord::class;

    protected static ?string $recordTitleAttribute = 'reference';

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-building-library';

    public static function getNavigationGroup(): string
    {
        return __('Operations');
    }

    public static function getNavigationSort(): int
    {
        return 43;
    }

    public static function getModelLabel(): string
    {
        return __('Bonded entry');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Bonded entries');
    }

    /**
     * Formulario de alta: nodo de depósito, almacén destino, plazo, moneda, incoterm, líneas y documentos.
     */
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('bonded_node_id')
                ->label(__('Bonded warehouse'))
                ->options(static fn (): array => self::bondedNodeOptions())
                ->searchable()
                ->native(false)
                ->required(),
            Select::make('destination_warehouse_id')
                ->label(__('Destination warehouse'))
                ->options(static fn (): array => self::warehouseOptions())
                ->searchable()
                ->native(false)
                ->required(),
            DatePicker::make('deadline')
                ->label(__('Regime deadline'))
                ->native(false)
                ->required(),
            TextInput::make('currency')
                ->label(__('Currency (ISO-3)'))
                ->default('BOB')
                ->required()
                ->maxLength(3),
            Select::make('incoterm')
                ->label(__('Incoterm'))
                ->options([
                    'EXW' => 'EXW',
                    'FOB' => 'FOB',
                    'CIF' => 'CIF',
                    'DAP' => 'DAP',
                    'DDP' => 'DDP',
                ])
                ->default('CIF')
                ->native(false),
            TextInput::make('purchase_order_number')
                ->label(__('Purchase order number'))
                ->maxLength(64),
            Repeater::make('lines')
                ->label(__('Lines'))
                ->schema([
                    TextInput::make('sku')
                        ->label(__('Product SKU'))
                        ->required()
                        ->maxLength(64),
                    TextInput::make('quantity')
                        ->label(__('Quantity'))
                        ->numeric()
                        ->minValue(1)
                        ->required(),
                    TextInput::make('unit_cost_cents')
                        ->label(__('Unit cost (cents)'))
                        ->numeric()
                        ->minValue(0)
                        ->required(),
                ])
                ->minItems(1)
                ->columns(3)
                ->addActionLabel(__('Add line')),
            Repeater::make('documents')
                ->label(__('Customs documents'))
                ->schema([
                    Select::make('type')
                        ->label(__('Document type'))
                        ->options(self::documentTypeOptions())
                        ->native(false)
                        ->required(),
                    TextInput::make('reference')
                        ->label(__('Reference'))
                        ->required()
                        ->maxLength(128),
                    DatePicker::make('issued_at')
                        ->label(__('Issued at'))
                        ->native(false),
                ])
                ->columns(3)
                ->addActionLabel(__('Add document'))
                ->default([]),
        ]);
    }

    /**
     * Vista de detalle (solo lectura): cabecera + líneas con nombre + SKU + documentos aduaneros.
     */
    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Bonded entry'))
                ->schema([
                    TextEntry::make('reference')->label(__('Reference')),
                    TextEntry::make('bonded_node_id')
                        ->label(__('Bonded warehouse'))
                        ->formatStateUsing(static fn (string $state): string => self::nodeLabel($state)),
                    TextEntry::make('destination_warehouse_id')
                        ->label(__('Destination warehouse'))
                        ->formatStateUsing(static fn (string $state): string => self::nodeLabel($state)),
                    TextEntry::make('currency')->label(__('Currency')),
                    TextEntry::make('incoterm')->label(__('Incoterm')),
                    TextEntry::make('deadline')
                        ->label(__('Regime deadline'))
                        ->badge()
                        ->color(static fn (mixed $state): string => self::deadlineColor(self::deadlineString($state)))
                        ->formatStateUsing(static fn (mixed $state): string => self::deadlineString($state)),
                    TextEntry::make('status')
                        ->label(__('Status'))
                        ->badge()
                        ->color(static fn (string $state): string => self::statusColor($state))
                        ->formatStateUsing(static fn (string $state): string => self::statusLabel($state)),
                ])
                ->columns(3),
            Section::make(__('Lines'))
                ->schema([
                    RepeatableEntry::make('lines')
                        ->label('')
                        ->schema([
                            TextEntry::make('sku')
                                ->label(__('Product'))
                                ->formatStateUsing(static fn (string $state): string => self::productLabel($state)),
                            TextEntry::make('quantity')->label(__('Quantity')),
                            TextEntry::make('unit_cost_cents')
                                ->label(__('Unit cost'))
                                ->formatStateUsing(static fn (int | string | null $state): string => number_format(((int) $state) / 100, 2)),
                        ])
                        ->columns(3),
                ]),
            Section::make(__('Customs documents'))
                ->schema([
                    RepeatableEntry::make('documents')
                        ->label('')
                        ->schema([
                            TextEntry::make('type')
                                ->label(__('Type'))
                                ->formatStateUsing(static fn (string $state): string => self::documentTypeLabel($state)),
                            TextEntry::make('reference')->label(__('Reference')),
                            TextEntry::make('issued_at')->label(__('Issued at')),
                        ])
                        ->columns(3),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordUrl(static fn (BondedEntryRecord $record): string => self::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('reference')
                    ->label(__('Reference'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('bonded_node_id')
                    ->label(__('Bonded warehouse'))
                    ->formatStateUsing(static fn (string $state): string => self::nodeLabel($state)),
                TextColumn::make('deadline')
                    ->label(__('Deadline'))
                    ->badge()
                    ->color(static fn (mixed $state): string => self::deadlineColor(self::deadlineString($state)))
                    ->formatStateUsing(static fn (mixed $state): string => self::deadlineString($state))
                    ->sortable(),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->color(static fn (string $state): string => self::statusColor($state))
                    ->formatStateUsing(static fn (string $state): string => self::statusLabel($state)),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Status'))
                    ->options([
                        'in_bond' => __('In bond'),
                        'nationalized' => __('Nationalized'),
                        'cancelled' => __('Cancelled'),
                    ])
                    ->native(false),
            ])
            ->recordActions([
                self::attachDocumentAction(),
                self::nationalizeAction(),
                self::cancelAction(),
            ]);
    }

    private static function attachDocumentAction(): Action
    {
        return Action::make('attachDocument')
            ->label(__('Attach document'))
            ->icon('heroicon-o-paper-clip')
            ->visible(static fn (BondedEntryRecord $record): bool => $record->status === 'in_bond')
            ->schema([
                Select::make('type')
                    ->label(__('Document type'))
                    ->options(self::documentTypeOptions())
                    ->native(false)
                    ->required(),
                TextInput::make('reference')->label(__('Reference'))->required()->maxLength(128),
                DatePicker::make('issued_at')->label(__('Issued at'))->native(false),
            ])
            ->action(static function (BondedEntryRecord $record, array $data): void {
                $issuedAt = $data['issued_at'] ?? null;
                app(CommandBus::class)->dispatch(new AttachCustomsDocument(
                    bondedEntryId: (string) $record->getKey(),
                    type: (string) ($data['type'] ?? ''),
                    reference: (string) ($data['reference'] ?? ''),
                    issuedAt: is_string($issuedAt) && $issuedAt !== '' ? $issuedAt : null,
                ));
                Notification::make()->title(__('Document attached'))->success()->send();
            });
    }

    private static function nationalizeAction(): Action
    {
        return Action::make('nationalize')
            ->label(__('Nationalize'))
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading(__('Nationalize bonded entry'))
            ->modalDescription(__('The goods become owned stock at the destination warehouse. This cannot be undone.'))
            ->visible(static fn (BondedEntryRecord $record): bool => $record->status === 'in_bond')
            ->schema([
                Select::make('warehouse_id')
                    ->label(__('Destination warehouse (optional override)'))
                    ->options(static fn (): array => self::warehouseOptions())
                    ->searchable()
                    ->native(false),
            ])
            ->action(static function (BondedEntryRecord $record, array $data): void {
                $warehouseId = $data['warehouse_id'] ?? null;
                app(CommandBus::class)->dispatch(new NationalizeBondedEntry(
                    bondedEntryId: (string) $record->getKey(),
                    warehouseIdOverride: is_string($warehouseId) && $warehouseId !== '' ? $warehouseId : null,
                ));
                Notification::make()->title(__('Bonded entry nationalized'))->success()->send();
            });
    }

    private static function cancelAction(): Action
    {
        return Action::make('cancel')
            ->label(__('Cancel'))
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(__('Cancel bonded entry'))
            ->visible(static fn (BondedEntryRecord $record): bool => $record->status === 'in_bond')
            ->schema([
                TextInput::make('reason')->label(__('Reason'))->required()->maxLength(255),
            ])
            ->action(static function (BondedEntryRecord $record, array $data): void {
                app(CommandBus::class)->dispatch(new CancelBondedEntry(
                    bondedEntryId: (string) $record->getKey(),
                    reason: (string) ($data['reason'] ?? ''),
                ));
                Notification::make()->title(__('Bonded entry cancelled'))->success()->send();
            });
    }

    /**
     * Opciones de nodos de depósito transitorio (NodeType bonded_warehouse), por nombre legible.
     *
     * @return array<string, string>
     */
    private static function bondedNodeOptions(): array
    {
        if (!DbSchema::hasTable('network_nodes')) {
            return [];
        }

        $options = [];
        $query = DB::table('network_nodes')->orderBy('name');
        if (DbSchema::hasColumn('network_nodes', 'type')) {
            $query->where('type', 'bonded_warehouse');
        }
        foreach ($query->get(['id', 'name', 'code']) as $node) {
            $options[(string) $node->id] = (string) $node->name.' ('.(string) $node->code.')';
        }

        return $options;
    }

    /**
     * Opciones de almacén destino: nodos de la red, por nombre legible (nunca el UUID).
     *
     * @return array<string, string>
     */
    private static function warehouseOptions(): array
    {
        if (!DbSchema::hasTable('network_nodes')) {
            return [];
        }

        $options = [];
        foreach (DB::table('network_nodes')->orderBy('name')->get(['id', 'name', 'code']) as $node) {
            $options[(string) $node->id] = (string) $node->name.' ('.(string) $node->code.')';
        }

        return $options;
    }

    /**
     * Etiqueta legible de un nodo por su id (nombre + código); si no resuelve, cae al propio valor.
     */
    private static function nodeLabel(string $nodeId): string
    {
        $nodeId = trim($nodeId);
        if ($nodeId === '' || !DbSchema::hasTable('network_nodes')) {
            return $nodeId;
        }
        $node = DB::table('network_nodes')->where('id', $nodeId)->first(['name', 'code']);
        if ($node === null) {
            return $nodeId;
        }

        return (string) $node->name.' ('.(string) $node->code.')';
    }

    /**
     * Etiqueta legible de un producto: "Nombre · SKU". Enriquece por el catálogo (QueryBus) si está
     * disponible; si no resuelve, cae al SKU. Nunca muestra "bulto" ni vacío.
     */
    private static function productLabel(string $sku): string
    {
        $sku = trim($sku);
        if ($sku === '') {
            return __('Product');
        }

        if (class_exists(GetProductBySku::class)) {
            try {
                $view = app(QueryBus::class)->ask(new GetProductBySku($sku));
                if (is_object($view) && method_exists($view, 'toArray')) {
                    $data = $view->toArray();
                    $name = is_array($data) && isset($data['name']) ? (string) $data['name'] : '';
                    if ($name !== '') {
                        return $name.' · '.$sku;
                    }
                }
            } catch (\Throwable) {
                // Catálogo no disponible o SKU inexistente: se cae al SKU.
            }
        }

        return $sku;
    }

    /**
     * @return array<string, string>
     */
    private static function documentTypeOptions(): array
    {
        return [
            'dui' => __('Import declaration (DUI)'),
            'poliza' => __('Import policy'),
            'manifiesto' => __('Cargo manifest'),
            'other' => __('Other'),
        ];
    }

    private static function documentTypeLabel(string $state): string
    {
        return self::documentTypeOptions()[$state] ?? $state;
    }

    private static function deadlineString(mixed $state): string
    {
        if ($state instanceof Carbon) {
            return $state->format('Y-m-d');
        }

        return trim((string) $state);
    }

    private static function deadlineColor(string $deadline): string
    {
        if ($deadline === '') {
            return 'gray';
        }
        $today = Carbon::now()->format('Y-m-d');
        if ($deadline < $today) {
            return 'danger';
        }
        if ($deadline <= Carbon::now()->addDays(7)->format('Y-m-d')) {
            return 'warning';
        }

        return 'success';
    }

    private static function statusColor(string $state): string
    {
        return match ($state) {
            'nationalized' => 'success',
            'in_bond' => 'info',
            'cancelled' => 'danger',
            default => 'gray',
        };
    }

    private static function statusLabel(string $state): string
    {
        return match ($state) {
            'in_bond' => __('In bond'),
            'nationalized' => __('Nationalized'),
            'cancelled' => __('Cancelled'),
            default => $state,
        };
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListBondedEntries::route('/'),
            'create' => CreateBondedEntry::route('/create'),
            'view' => ViewBondedEntry::route('/{record}'),
        ];
    }
}
