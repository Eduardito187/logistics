<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Filament\Resources;

use Commerce\Catalog\Application\Query\GetProductBySku\GetProductBySku;
use Filament\Actions\Action;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;
use Logistics\Replenishment\Application\Command\ApproveSupplyOrder\ApproveSupplyOrder;
use Logistics\Replenishment\Application\Command\CancelSupplyOrder\CancelSupplyOrder;
use Logistics\Replenishment\Application\Command\MarkSupplyOrderInTransit\MarkSupplyOrderInTransit;
use Logistics\Replenishment\Application\Command\MarkSupplyOrderReceived\MarkSupplyOrderReceived;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Model\SupplyOrderRecord;
use Logistics\Replenishment\Presentation\Filament\Resources\SupplyOrderResource\Pages\CreateSupplyOrder;
use Logistics\Replenishment\Presentation\Filament\Resources\SupplyOrderResource\Pages\ListSupplyOrders;
use Logistics\Replenishment\Presentation\Filament\Resources\SupplyOrderResource\Pages\ViewSupplyOrder;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Logistics\Shared\Presentation\Filament\Concerns\PlainNavigationLabel;

/**
 * Admin de órdenes de abastecimiento/reposición (CD↔tienda). Filament se apoya en SupplyOrderRecord como
 * proyección de lectura; TODA mutación (crear, aprobar, poner en tránsito, recibir, anular) se hace por el
 * CommandBus CQRS.
 *
 * Sin UUID visible: la orden se identifica por su referencia humana (`REP-000123`), los nodos de origen y
 * destino se eligen por select buscable por nombre, y las líneas muestran nombre + SKU del producto (nunca
 * "bulto").
 */
final class SupplyOrderResource extends Resource
{
    use OfficeOnly;
    use PlainNavigationLabel;

    protected static ?string $model = SupplyOrderRecord::class;

    protected static ?string $recordTitleAttribute = 'reference';

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-arrow-path-rounded-square';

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
        return 44;
    }

    public static function getModelLabel(): string
    {
        return __('Supply order');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Supply orders');
    }

    /**
     * Formulario de alta: nodo de origen, nodo de destino y líneas (SKU + cantidad).
     */
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('origin_node_id')
                ->label(__('Origin node'))
                ->options(static fn (): array => self::nodeOptions())
                ->searchable()
                ->native(false)
                ->required(),
            Select::make('destination_node_id')
                ->label(__('Destination node'))
                ->options(static fn (): array => self::nodeOptions())
                ->searchable()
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
                ])
                ->minItems(1)
                ->columns(2)
                ->addActionLabel(__('Add line')),
        ]);
    }

    /**
     * Vista de detalle (solo lectura): cabecera + líneas con nombre + SKU.
     */
    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Supply order'))
                ->schema([
                    TextEntry::make('reference')->label(__('Reference')),
                    TextEntry::make('origin_node_id')
                        ->label(__('Origin node'))
                        ->formatStateUsing(static fn (string $state): string => self::nodeLabel($state)),
                    TextEntry::make('destination_node_id')
                        ->label(__('Destination node'))
                        ->formatStateUsing(static fn (string $state): string => self::nodeLabel($state)),
                    TextEntry::make('status')
                        ->label(__('Status'))
                        ->badge()
                        ->color(static fn (string $state): string => self::statusColor($state))
                        ->formatStateUsing(static fn (string $state): string => self::statusLabel($state)),
                ])
                ->columns(2),
            Section::make(__('Lines'))
                ->schema([
                    RepeatableEntry::make('lines')
                        ->label('')
                        ->schema([
                            TextEntry::make('sku')
                                ->label(__('Product'))
                                ->formatStateUsing(static fn (string $state): string => self::productLabel($state)),
                            TextEntry::make('quantity')->label(__('Quantity')),
                        ])
                        ->columns(2),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordUrl(static fn (SupplyOrderRecord $record): string => self::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('reference')
                    ->label(__('Reference'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('origin_node_id')
                    ->label(__('Origin node'))
                    ->formatStateUsing(static fn (string $state): string => self::nodeLabel($state)),
                TextColumn::make('destination_node_id')
                    ->label(__('Destination node'))
                    ->formatStateUsing(static fn (string $state): string => self::nodeLabel($state)),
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
                        'in_transit' => __('In transit'),
                        'received' => __('Received'),
                        'cancelled' => __('Cancelled'),
                    ])
                    ->native(false),
            ])
            ->emptyStateHeading(__('No supply orders yet'))
            ->emptyStateDescription(__('Supply orders move stock between warehouses and stores to restock them. Create the first one to plan a transfer.'))
            ->emptyStateIcon('heroicon-o-arrow-path-rounded-square')
            ->recordActions([
                self::approveAction(),
                self::markInTransitAction(),
                self::markReceivedAction(),
                self::cancelAction(),
            ]);
    }

    private static function approveAction(): Action
    {
        return Action::make('approve')
            ->label(__('Approve'))
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading(__('Approve supply order'))
            ->modalDescription(__('The transfer shipment from origin to destination will be created. This cannot be undone.'))
            ->visible(static fn (SupplyOrderRecord $record): bool => $record->status === 'draft')
            ->action(static function (SupplyOrderRecord $record): void {
                app(CommandBus::class)->dispatch(new ApproveSupplyOrder((string) $record->getKey()));
                Notification::make()->title(__('Supply order approved'))->success()->send();
            });
    }

    private static function markInTransitAction(): Action
    {
        return Action::make('markInTransit')
            ->label(__('Mark in transit'))
            ->icon('heroicon-o-truck')
            ->visible(static fn (SupplyOrderRecord $record): bool => $record->status === 'approved')
            ->action(static function (SupplyOrderRecord $record): void {
                app(CommandBus::class)->dispatch(new MarkSupplyOrderInTransit((string) $record->getKey()));
                Notification::make()->title(__('Supply order in transit'))->success()->send();
            });
    }

    private static function markReceivedAction(): Action
    {
        return Action::make('markReceived')
            ->label(__('Mark received'))
            ->icon('heroicon-o-inbox-arrow-down')
            ->color('success')
            ->visible(static fn (SupplyOrderRecord $record): bool => $record->status === 'in_transit')
            ->action(static function (SupplyOrderRecord $record): void {
                app(CommandBus::class)->dispatch(new MarkSupplyOrderReceived((string) $record->getKey()));
                Notification::make()->title(__('Supply order received'))->success()->send();
            });
    }

    private static function cancelAction(): Action
    {
        return Action::make('cancel')
            ->label(__('Cancel'))
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(__('Cancel supply order'))
            ->visible(static fn (SupplyOrderRecord $record): bool => in_array($record->status, ['draft', 'approved'], true))
            ->schema([
                TextInput::make('reason')->label(__('Reason'))->required()->maxLength(255),
            ])
            ->action(static function (SupplyOrderRecord $record, array $data): void {
                app(CommandBus::class)->dispatch(new CancelSupplyOrder(
                    supplyOrderId: (string) $record->getKey(),
                    reason: (string) ($data['reason'] ?? ''),
                ));
                Notification::make()->title(__('Supply order cancelled'))->success()->send();
            });
    }

    /**
     * Opciones de nodos de la red, por nombre legible (nunca el UUID).
     *
     * @return array<string, string>
     */
    private static function nodeOptions(): array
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

    private static function statusColor(string $state): string
    {
        return match ($state) {
            'received' => 'success',
            'approved' => 'info',
            'in_transit' => 'warning',
            'cancelled' => 'danger',
            default => 'gray',
        };
    }

    private static function statusLabel(string $state): string
    {
        return match ($state) {
            'draft' => __('Draft'),
            'approved' => __('Approved'),
            'in_transit' => __('In transit'),
            'received' => __('Received'),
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
            'index' => ListSupplyOrders::route('/'),
            'create' => CreateSupplyOrder::route('/create'),
            'view' => ViewSupplyOrder::route('/{record}'),
        ];
    }
}
