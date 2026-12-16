<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Filament\Resources;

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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;
use Logistics\Replenishment\Application\Command\CancelCollectionOrder\CancelCollectionOrder;
use Logistics\Replenishment\Application\Command\DispatchCollectionOrder\DispatchCollectionOrder;
use Logistics\Replenishment\Application\Command\MarkCollectionOrderCompleted\MarkCollectionOrderCompleted;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Model\CollectionOrderRecord;
use Logistics\Replenishment\Presentation\Filament\Resources\CollectionOrderResource\Pages\CreateCollectionOrder;
use Logistics\Replenishment\Presentation\Filament\Resources\CollectionOrderResource\Pages\ListCollectionOrders;
use Logistics\Replenishment\Presentation\Filament\Resources\CollectionOrderResource\Pages\ViewCollectionOrder;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Logistics\Shared\Presentation\Filament\Concerns\PlainNavigationLabel;

/**
 * Admin de órdenes de recojo multi-origen: un vehículo recorre N nodos de origen y consolida en 1 nodo
 * destino. Filament se apoya en CollectionOrderRecord como proyección de lectura; TODA mutación (crear,
 * despachar, completar, anular) se hace por el CommandBus CQRS.
 *
 * Sin UUID visible: la orden se identifica por su referencia humana (`COL-000123`), los nodos y el vehículo
 * se eligen por select buscable por nombre/placa (nunca el UUID).
 */
final class CollectionOrderResource extends Resource
{
    use OfficeOnly;
    use PlainNavigationLabel;

    protected static ?string $model = CollectionOrderRecord::class;

    protected static ?string $recordTitleAttribute = 'reference';

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-truck';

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
        return 45;
    }

    public static function getModelLabel(): string
    {
        return __('Collection order');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Collection orders');
    }

    /**
     * Formulario de alta: nodo de consolidación y puntos de recojo (nodo de origen + geo opcional).
     */
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('consolidation_node_id')
                ->label(__('Consolidation node'))
                ->options(static fn (): array => self::nodeOptions())
                ->searchable()
                ->native(false)
                ->required(),
            Repeater::make('pickups')
                ->label(__('Pickup points'))
                ->schema([
                    Select::make('node_id')
                        ->label(__('Origin node'))
                        ->options(static fn (): array => self::nodeOptions())
                        ->searchable()
                        ->native(false)
                        ->required(),
                    TextInput::make('lat')
                        ->label(__('Latitude'))
                        ->numeric(),
                    TextInput::make('lng')
                        ->label(__('Longitude'))
                        ->numeric(),
                    TextInput::make('address')
                        ->label(__('Address'))
                        ->maxLength(255),
                ])
                ->minItems(1)
                ->columns(2)
                ->addActionLabel(__('Add pickup point')),
        ]);
    }

    /**
     * Vista de detalle (solo lectura): cabecera + puntos de recojo (nodo por nombre).
     */
    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Collection order'))
                ->schema([
                    TextEntry::make('reference')->label(__('Reference')),
                    TextEntry::make('consolidation_node_id')
                        ->label(__('Consolidation node'))
                        ->formatStateUsing(static fn (string $state): string => self::nodeLabel($state)),
                    TextEntry::make('vehicle_id')
                        ->label(__('Vehicle'))
                        ->formatStateUsing(static fn (?string $state): string => self::vehicleLabel($state)),
                    TextEntry::make('date')->label(__('Date')),
                    TextEntry::make('status')
                        ->label(__('Status'))
                        ->badge()
                        ->color(static fn (string $state): string => self::statusColor($state))
                        ->formatStateUsing(static fn (string $state): string => self::statusLabel($state)),
                ])
                ->columns(2),
            Section::make(__('Pickup points'))
                ->schema([
                    RepeatableEntry::make('pickups')
                        ->label('')
                        ->schema([
                            TextEntry::make('node_id')
                                ->label(__('Origin node'))
                                ->formatStateUsing(static fn (string $state): string => self::nodeLabel($state)),
                            TextEntry::make('address')->label(__('Address')),
                        ])
                        ->columns(2),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordUrl(static fn (CollectionOrderRecord $record): string => self::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('reference')
                    ->label(__('Reference'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('consolidation_node_id')
                    ->label(__('Consolidation node'))
                    ->formatStateUsing(static fn (string $state): string => self::nodeLabel($state)),
                TextColumn::make('vehicle_id')
                    ->label(__('Vehicle'))
                    ->formatStateUsing(static fn (?string $state): string => self::vehicleLabel($state)),
                TextColumn::make('date')
                    ->label(__('Date'))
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
                        'draft' => __('Draft'),
                        'dispatched' => __('Dispatched'),
                        'completed' => __('Completed'),
                        'cancelled' => __('Cancelled'),
                    ])
                    ->native(false),
            ])
            ->emptyStateHeading(__('No collection orders yet'))
            ->emptyStateDescription(__('Collection orders send a vehicle to pick up goods from several places and bring them to one hub. Create the first one to plan a pickup run.'))
            ->emptyStateIcon('heroicon-o-truck')
            ->recordActions([
                self::dispatchAction(),
                self::completeAction(),
                self::cancelAction(),
            ]);
    }

    private static function dispatchAction(): Action
    {
        return Action::make('dispatch')
            ->label(__('Dispatch'))
            ->icon('heroicon-o-paper-airplane')
            ->color('success')
            ->modalHeading(__('Dispatch collection order'))
            ->modalDescription(__('A collection route is built for the assigned vehicle on the chosen date.'))
            ->visible(static fn (CollectionOrderRecord $record): bool => $record->status === 'draft')
            ->schema([
                Select::make('vehicle_id')
                    ->label(__('Vehicle'))
                    ->options(static fn (): array => self::vehicleOptions())
                    ->searchable()
                    ->native(false)
                    ->required(),
                DatePicker::make('date')
                    ->label(__('Date'))
                    ->native(false)
                    ->required(),
            ])
            ->action(static function (CollectionOrderRecord $record, array $data): void {
                app(CommandBus::class)->dispatch(new DispatchCollectionOrder(
                    collectionOrderId: (string) $record->getKey(),
                    vehicleId: (string) ($data['vehicle_id'] ?? ''),
                    date: (string) ($data['date'] ?? ''),
                ));
                Notification::make()->title(__('Collection order dispatched'))->success()->send();
            });
    }

    private static function completeAction(): Action
    {
        return Action::make('complete')
            ->label(__('Complete'))
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading(__('Complete collection order'))
            ->visible(static fn (CollectionOrderRecord $record): bool => $record->status === 'dispatched')
            ->action(static function (CollectionOrderRecord $record): void {
                app(CommandBus::class)->dispatch(new MarkCollectionOrderCompleted((string) $record->getKey()));
                Notification::make()->title(__('Collection order completed'))->success()->send();
            });
    }

    private static function cancelAction(): Action
    {
        return Action::make('cancel')
            ->label(__('Cancel'))
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(__('Cancel collection order'))
            ->visible(static fn (CollectionOrderRecord $record): bool => in_array($record->status, ['draft', 'dispatched'], true))
            ->schema([
                TextInput::make('reason')->label(__('Reason'))->required()->maxLength(255),
            ])
            ->action(static function (CollectionOrderRecord $record, array $data): void {
                app(CommandBus::class)->dispatch(new CancelCollectionOrder(
                    collectionOrderId: (string) $record->getKey(),
                    reason: (string) ($data['reason'] ?? ''),
                ));
                Notification::make()->title(__('Collection order cancelled'))->success()->send();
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
     * Opciones de vehículos de la flota propia, por placa legible (nunca el UUID).
     *
     * @return array<string, string>
     */
    private static function vehicleOptions(): array
    {
        if (!DbSchema::hasTable('fleet_vehicles')) {
            return [];
        }

        $options = [];
        foreach (DB::table('fleet_vehicles')->orderBy('plate')->get(['id', 'plate']) as $vehicle) {
            $options[(string) $vehicle->id] = (string) $vehicle->plate;
        }

        return $options;
    }

    /**
     * Etiqueta legible de un vehículo por su id (placa); si no resuelve o es nulo, cae a un guion.
     */
    private static function vehicleLabel(?string $vehicleId): string
    {
        $vehicleId = trim((string) $vehicleId);
        if ($vehicleId === '' || !DbSchema::hasTable('fleet_vehicles')) {
            return $vehicleId === '' ? '—' : $vehicleId;
        }
        $vehicle = DB::table('fleet_vehicles')->where('id', $vehicleId)->first(['plate']);
        if ($vehicle === null) {
            return $vehicleId;
        }

        return (string) $vehicle->plate;
    }

    private static function statusColor(string $state): string
    {
        return match ($state) {
            'completed' => 'success',
            'dispatched' => 'info',
            'cancelled' => 'danger',
            default => 'gray',
        };
    }

    private static function statusLabel(string $state): string
    {
        return match ($state) {
            'draft' => __('Draft'),
            'dispatched' => __('Dispatched'),
            'completed' => __('Completed'),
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
            'index' => ListCollectionOrders::route('/'),
            'create' => CreateCollectionOrder::route('/create'),
            'view' => ViewCollectionOrder::route('/{record}'),
        ];
    }
}
