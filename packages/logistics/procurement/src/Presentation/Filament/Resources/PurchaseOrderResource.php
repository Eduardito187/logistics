<?php

declare(strict_types=1);

namespace Logistics\Procurement\Presentation\Filament\Resources;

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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;
use Logistics\Procurement\Application\Command\ApprovePurchaseOrder\ApprovePurchaseOrder;
use Logistics\Procurement\Application\Command\CancelPurchaseOrder\CancelPurchaseOrder;
use Logistics\Procurement\Application\Command\ClosePurchaseOrder\ClosePurchaseOrder;
use Logistics\Procurement\Application\Command\ReceivePurchaseOrder\ReceivePurchaseOrder;
use Logistics\Procurement\Application\Command\SetPurchaseOrderLines\SetPurchaseOrderLines;
use Logistics\Procurement\Infrastructure\Persistence\Eloquent\Model\PurchaseOrderRecord;
use Logistics\Procurement\Infrastructure\Persistence\Eloquent\Model\SupplierRecord;
use Logistics\Procurement\Presentation\Filament\Resources\PurchaseOrderResource\Pages\CreatePurchaseOrder;
use Logistics\Procurement\Presentation\Filament\Resources\PurchaseOrderResource\Pages\ListPurchaseOrders;
use Logistics\Procurement\Presentation\Filament\Resources\PurchaseOrderResource\Pages\ViewPurchaseOrder;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Logistics\Shared\Presentation\Filament\Concerns\PlainNavigationLabel;

/**
 * Admin de órdenes de compra. Filament se apoya en PurchaseOrderRecord como proyección de lectura; TODA
 * mutación (crear, editar líneas, aprobar, recibir, cerrar, cancelar) se hace por el CommandBus CQRS.
 *
 * Sin UUID visible: la orden se identifica por su número humano (`PO-000123`), el proveedor se elige por
 * select buscable por razón social y las líneas muestran nombre + SKU del producto (nunca "bulto").
 */
final class PurchaseOrderResource extends Resource
{
    use OfficeOnly;
    use PlainNavigationLabel;

    protected static ?string $model = PurchaseOrderRecord::class;

    protected static ?string $recordTitleAttribute = 'number';

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-clipboard-document-list';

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
        return 41;
    }

    public static function getModelLabel(): string
    {
        return __('Purchase order');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Purchase orders');
    }

    /**
     * Formulario de alta: proveedor (select buscable por razón social), moneda, incoterm y líneas.
     */
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('supplier_id')
                ->label(__('Supplier'))
                ->options(static fn (): array => SupplierRecord::query()
                    ->where('status', 'active')
                    ->orderBy('legal_name')
                    ->pluck('legal_name', 'id')
                    ->all())
                ->searchable()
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
                ->default('EXW')
                ->native(false)
                ->required(),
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
        ]);
    }

    /**
     * Vista de detalle (solo lectura): cabecera + líneas con nombre + SKU, recibido y pendiente.
     */
    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Purchase order'))
                ->schema([
                    TextEntry::make('number')->label(__('Number')),
                    TextEntry::make('supplier.legal_name')->label(__('Supplier')),
                    TextEntry::make('currency')->label(__('Currency')),
                    TextEntry::make('incoterm')->label(__('Incoterm')),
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
                            TextEntry::make('quantity')->label(__('Ordered')),
                            TextEntry::make('received_quantity')->label(__('Received')),
                            TextEntry::make('unit_cost_cents')
                                ->label(__('Unit cost'))
                                ->formatStateUsing(static fn (int | string | null $state): string => number_format(((int) $state) / 100, 2)),
                        ])
                        ->columns(4),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(static function (Builder $query): Builder {
                /** @var Builder<PurchaseOrderRecord> $query */
                return $query->with('supplier');
            })
            ->recordUrl(static fn (PurchaseOrderRecord $record): string => self::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('number')
                    ->label(__('Number'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('supplier.legal_name')
                    ->label(__('Supplier'))
                    ->searchable(),
                TextColumn::make('currency')->label(__('Currency')),
                TextColumn::make('incoterm')->label(__('Incoterm')),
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
                        'draft' => __('Draft'),
                        'approved' => __('Approved'),
                        'partially_received' => __('Partially received'),
                        'received' => __('Received'),
                        'closed' => __('Closed'),
                        'cancelled' => __('Cancelled'),
                    ])
                    ->native(false),
            ])
            ->emptyStateHeading(__('No purchase orders yet'))
            ->emptyStateDescription(__('Purchase orders are what you buy from suppliers. Create the first one to start ordering.'))
            ->emptyStateIcon('heroicon-o-clipboard-document-list')
            ->recordActions([
                self::editLinesAction(),
                self::approveAction(),
                self::receiveAction(),
                self::closeAction(),
                self::cancelAction(),
            ]);
    }

    private static function editLinesAction(): Action
    {
        return Action::make('editLines')
            ->label(__('Edit lines'))
            ->icon('heroicon-o-pencil-square')
            ->visible(static fn (PurchaseOrderRecord $record): bool => $record->status === 'draft')
            ->fillForm(static fn (PurchaseOrderRecord $record): array => ['lines' => $record->lines])
            ->schema([
                Repeater::make('lines')
                    ->label(__('Lines'))
                    ->schema([
                        TextInput::make('sku')->label(__('Product SKU'))->required()->maxLength(64),
                        TextInput::make('quantity')->label(__('Quantity'))->numeric()->minValue(1)->required(),
                        TextInput::make('unit_cost_cents')->label(__('Unit cost (cents)'))->numeric()->minValue(0)->required(),
                    ])
                    ->minItems(1)
                    ->columns(3),
            ])
            ->action(static function (PurchaseOrderRecord $record, array $data): void {
                app(CommandBus::class)->dispatch(new SetPurchaseOrderLines(
                    purchaseOrderId: (string) $record->getKey(),
                    lines: self::normalizeFormLines($data['lines'] ?? []),
                ));
                Notification::make()->title(__('Lines updated'))->success()->send();
            });
    }

    private static function approveAction(): Action
    {
        return Action::make('approve')
            ->label(__('Approve'))
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading(__('Approve purchase order'))
            ->visible(static fn (PurchaseOrderRecord $record): bool => $record->status === 'draft')
            ->action(static function (PurchaseOrderRecord $record): void {
                app(CommandBus::class)->dispatch(new ApprovePurchaseOrder((string) $record->getKey()));
                Notification::make()->title(__('Purchase order approved'))->success()->send();
            });
    }

    private static function receiveAction(): Action
    {
        return Action::make('receive')
            ->label(__('Receive'))
            ->icon('heroicon-o-inbox-arrow-down')
            ->color('primary')
            ->modalHeading(__('Receive goods'))
            ->modalSubmitActionLabel(__('Register reception'))
            ->visible(static fn (PurchaseOrderRecord $record): bool => in_array($record->status, ['approved', 'partially_received'], true))
            ->schema([
                Select::make('warehouse_id')
                    ->label(__('Warehouse'))
                    ->options(static fn (): array => self::warehouseOptions())
                    ->searchable()
                    ->native(false)
                    ->required(),
                Repeater::make('lines')
                    ->label(__('Received lines'))
                    ->schema([
                        Select::make('sku')
                            ->label(__('Product'))
                            ->options(static fn (PurchaseOrderRecord $record): array => self::lineOptions($record))
                            ->searchable()
                            ->native(false)
                            ->required(),
                        TextInput::make('accepted')
                            ->label(__('Accepted quantity'))
                            ->numeric()
                            ->minValue(1)
                            ->required(),
                        DatePicker::make('expires_at')
                            ->label(__('Expires at'))
                            ->native(false),
                    ])
                    ->minItems(1)
                    ->columns(3),
            ])
            ->action(static function (PurchaseOrderRecord $record, array $data): void {
                $lines = [];
                foreach (is_array($data['lines'] ?? null) ? $data['lines'] : [] as $line) {
                    if (!is_array($line)) {
                        continue;
                    }
                    $expiresAt = $line['expires_at'] ?? null;
                    $lines[] = [
                        'sku' => (string) ($line['sku'] ?? ''),
                        'accepted' => (int) ($line['accepted'] ?? 0),
                        'expiresAt' => is_string($expiresAt) && $expiresAt !== '' ? $expiresAt : null,
                    ];
                }

                app(CommandBus::class)->dispatch(new ReceivePurchaseOrder(
                    purchaseOrderId: (string) $record->getKey(),
                    warehouseId: (string) ($data['warehouse_id'] ?? ''),
                    lines: $lines,
                ));
                Notification::make()->title(__('Reception registered'))->success()->send();
            });
    }

    private static function closeAction(): Action
    {
        return Action::make('close')
            ->label(__('Close'))
            ->icon('heroicon-o-lock-closed')
            ->requiresConfirmation()
            ->modalHeading(__('Close purchase order'))
            ->visible(static fn (PurchaseOrderRecord $record): bool => in_array($record->status, ['received', 'partially_received'], true))
            ->action(static function (PurchaseOrderRecord $record): void {
                app(CommandBus::class)->dispatch(new ClosePurchaseOrder((string) $record->getKey()));
                Notification::make()->title(__('Purchase order closed'))->success()->send();
            });
    }

    private static function cancelAction(): Action
    {
        return Action::make('cancel')
            ->label(__('Cancel'))
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(__('Cancel purchase order'))
            ->modalDescription(__('Only orders without any reception can be cancelled.'))
            ->visible(static fn (PurchaseOrderRecord $record): bool => in_array($record->status, ['draft', 'approved'], true))
            ->action(static function (PurchaseOrderRecord $record): void {
                app(CommandBus::class)->dispatch(new CancelPurchaseOrder((string) $record->getKey()));
                Notification::make()->title(__('Purchase order cancelled'))->success()->send();
            });
    }

    /**
     * Opciones de almacén de recepción: nodos de la red, por nombre legible (nunca el UUID). Tolerante:
     * si la tabla no existe, devuelve vacío.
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
     * Opciones de SKU de una orden, etiquetadas con nombre + SKU del producto.
     *
     * @return array<string, string>
     */
    private static function lineOptions(PurchaseOrderRecord $record): array
    {
        $options = [];
        foreach ($record->lines as $line) {
            if (is_array($line) && isset($line['sku'])) {
                $sku = (string) $line['sku'];
                $options[$sku] = self::productLabel($sku);
            }
        }

        return $options;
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

    private static function statusColor(string $state): string
    {
        return match ($state) {
            'received', 'closed' => 'success',
            'partially_received', 'approved' => 'info',
            'cancelled' => 'danger',
            default => 'gray',
        };
    }

    private static function statusLabel(string $state): string
    {
        return match ($state) {
            'draft' => __('Draft'),
            'approved' => __('Approved'),
            'partially_received' => __('Partially received'),
            'received' => __('Received'),
            'closed' => __('Closed'),
            'cancelled' => __('Cancelled'),
            default => $state,
        };
    }

    /**
     * @param  array<int|string, mixed>                                      $raw
     * @return list<array{sku: string, quantity: int, unit_cost_cents: int}>
     */
    private static function normalizeFormLines(array $raw): array
    {
        $lines = [];
        foreach ($raw as $line) {
            if (!is_array($line)) {
                continue;
            }
            $lines[] = [
                'sku' => (string) ($line['sku'] ?? ''),
                'quantity' => (int) ($line['quantity'] ?? 0),
                'unit_cost_cents' => (int) ($line['unit_cost_cents'] ?? 0),
            ];
        }

        return $lines;
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListPurchaseOrders::route('/'),
            'create' => CreatePurchaseOrder::route('/create'),
            'view' => ViewPurchaseOrder::route('/{record}'),
        ];
    }
}
