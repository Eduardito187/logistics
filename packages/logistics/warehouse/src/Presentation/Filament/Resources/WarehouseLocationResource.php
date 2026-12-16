<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Filament\Resources;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Presentation\Filament\Concerns\PlainNavigationLabel;
use Logistics\Warehouse\Application\Command\ActivateLocation\ActivateLocation;
use Logistics\Warehouse\Application\Command\DeactivateLocation\DeactivateLocation;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLocationRecord;
use Logistics\Warehouse\Presentation\Filament\Concerns\WarehouseKeeperOnly;
use Logistics\Warehouse\Presentation\Filament\Resources\WarehouseLocationResource\Pages\CreateWarehouseLocation;
use Logistics\Warehouse\Presentation\Filament\Resources\WarehouseLocationResource\Pages\ListWarehouseLocations;
use Logistics\Warehouse\Presentation\Filament\Resources\WarehouseLocationResource\Pages\ViewWarehouseLocation;
use Logistics\Warehouse\Presentation\Filament\Support\WarehouseNodeNames;

/**
 * Maestro de ubicaciones de almacén del WMS propio (OLA 3.1).
 *
 * Filament se apoya en WarehouseLocationRecord como proyección de lectura. El ALTA y los cambios de estado
 * (activar/desactivar, individual o en lote) NO escriben el record directo: despachan comandos al CommandBus
 * CQRS (respetan el invariante de código único por nodo y el outbox). No hay edición genérica del record.
 *
 * Grupo de navegación: **Move goods** (el trabajo diario de mover mercadería), uno de los 5 grupos vigentes
 * del panel (Move goods, Orders & customers, Fleet & people, Numbers, Settings): NO se crea un grupo
 * "Warehouse" ni "Network".
 *
 * Alcance: {@see WarehouseKeeperOnly} (W-053). La sección la ven oficina + almacenero; activar/desactivar
 * (cambia la disponibilidad operativa de la ubicación) lo hace solo quien puede ajustar inventario
 * (administrador + almacenero).
 *
 * Texto visible en inglés (regla 5); comentarios en español (regla 6). Sin UUID visible: el nodo se muestra
 * y se elige por su nombre (Select buscable con datos reales de network_nodes).
 *
 * @extends resource<WarehouseLocationRecord>
 */
final class WarehouseLocationResource extends Resource
{
    use PlainNavigationLabel;
    use WarehouseKeeperOnly;

    protected static ?string $model = WarehouseLocationRecord::class;

    protected static ?string $recordTitleAttribute = 'code';

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-map-pin';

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
        return 30;
    }

    public static function getModelLabel(): string
    {
        return __('Warehouse location');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Warehouse locations');
    }

    /**
     * Formulario de alta. Solo los campos que admite el comando CreateLocation; el nodo se elige por su
     * nombre (buscable, datos reales), nunca por UUID.
     */
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Location'))
                ->schema([
                    Select::make('node_id')
                        ->label(__('Node'))
                        ->options(WarehouseNodeNames::map())
                        ->searchable()
                        ->required()
                        ->native(false),
                    TextInput::make('code')
                        ->label(__('Code'))
                        ->helperText(__('Human-readable code, unique within the node (e.g. A-01-03-B).'))
                        ->required()
                        ->maxLength(64),
                    TextInput::make('zone')
                        ->label(__('Zone'))
                        ->required()
                        ->maxLength(64),
                    TextInput::make('aisle')
                        ->label(__('Aisle'))
                        ->maxLength(64),
                    TextInput::make('rack')
                        ->label(__('Rack'))
                        ->maxLength(64),
                    TextInput::make('bin')
                        ->label(__('Bin'))
                        ->maxLength(64),
                ])
                ->columns(2),
        ]);
    }

    /**
     * Vista de detalle (solo lectura) de una ubicación.
     */
    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Location'))
                ->schema([
                    TextEntry::make('code')->label(__('Code')),
                    TextEntry::make('node_id')
                        ->label(__('Node'))
                        ->formatStateUsing(static fn (string $state): string => WarehouseNodeNames::label($state)),
                    TextEntry::make('zone')->label(__('Zone')),
                    TextEntry::make('aisle')->label(__('Aisle'))->placeholder('—'),
                    TextEntry::make('rack')->label(__('Rack'))->placeholder('—'),
                    TextEntry::make('bin')->label(__('Bin'))->placeholder('—'),
                    TextEntry::make('active')
                        ->label(__('Status'))
                        ->badge()
                        ->state(static fn (WarehouseLocationRecord $record): string => $record->active ? __('Active') : __('Inactive'))
                        ->color(static fn (WarehouseLocationRecord $record): string => $record->active ? 'success' : 'gray'),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label(__('Code'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('node_id')
                    ->label(__('Node'))
                    ->formatStateUsing(static fn (string $state): string => WarehouseNodeNames::label($state)),
                TextColumn::make('zone')
                    ->label(__('Zone'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('aisle')->label(__('Aisle'))->placeholder('—')->toggleable(),
                TextColumn::make('rack')->label(__('Rack'))->placeholder('—')->toggleable(),
                TextColumn::make('bin')->label(__('Bin'))->placeholder('—')->toggleable(),
                IconColumn::make('active')
                    ->label(__('Active'))
                    ->boolean()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('active')
                    ->label(__('Status'))
                    ->options([
                        '1' => __('Active'),
                        '0' => __('Inactive'),
                    ])
                    ->query(static function (Builder $query, array $data): Builder {
                        /** @var Builder<WarehouseLocationRecord> $query */
                        $value = $data['value'] ?? null;
                        if ($value === '1') {
                            return $query->where('active', true);
                        }
                        if ($value === '0') {
                            return $query->where('active', false);
                        }

                        return $query;
                    })
                    ->native(false),
            ])
            // Alto volumen (ubicaciones × nodos): no consultar al pintar y acotar la paginación.
            ->deferLoading()
            ->paginationPageOptions([25, 50, 100])
            ->recordActions([
                ViewAction::make(),
                // Desactivar: despacha DeactivateLocation al bus. Solo visible si está activa.
                Action::make('deactivate')
                    ->label(__('Deactivate'))
                    ->icon('heroicon-o-no-symbol')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(__('Deactivate location'))
                    ->modalDescription(__('The location will be taken out of use until reactivated.'))
                    ->visible(static fn (WarehouseLocationRecord $record): bool => $record->active && self::canAdjustInventory())
                    ->action(static function (WarehouseLocationRecord $record): void {
                        app(CommandBus::class)->dispatch(new DeactivateLocation((string) $record->getKey()));

                        Notification::make()
                            ->title(__('Location deactivated'))
                            ->success()
                            ->send();
                    }),
                // Activar: despacha ActivateLocation al bus. Solo visible si está inactiva.
                Action::make('activate')
                    ->label(__('Activate'))
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading(__('Activate location'))
                    ->modalDescription(__('The location will be available for receiving and picking again.'))
                    ->visible(static fn (WarehouseLocationRecord $record): bool => !$record->active && self::canAdjustInventory())
                    ->action(static function (WarehouseLocationRecord $record): void {
                        app(CommandBus::class)->dispatch(new ActivateLocation((string) $record->getKey()));

                        Notification::make()
                            ->title(__('Location activated'))
                            ->success()
                            ->send();
                    }),
            ])
            // Activar/desactivar EN LOTE (W-048/W-049): cada fila despacha su comando al bus CQRS (nunca
            // escribe el record directo). Solo visible para quien puede ajustar inventario.
            ->toolbarActions([
                BulkActionGroup::make([
                    self::bulkStateAction('activateLocations', true),
                    self::bulkStateAction('deactivateLocations', false),
                ])->visible(static fn (): bool => self::canAdjustInventory()),
            ])
            ->emptyStateHeading(__('No locations yet'))
            ->emptyStateDescription(__('Locations are the storage spots in a warehouse, such as an aisle, rack, or bin. Add them to organize where products are kept.'))
            ->emptyStateIcon('heroicon-o-map-pin');
    }

    /**
     * Acción masiva de cambio de estado: activa (`$activate = true`) o desactiva cada ubicación seleccionada
     * despachando su comando al bus CQRS. Omite las filas que ya están en el estado destino (idempotente) y
     * cuenta cuántas cambiaron para el aviso final.
     */
    private static function bulkStateAction(string $name, bool $activate): BulkAction
    {
        return BulkAction::make($name)
            ->label($activate ? __('Activate') : __('Deactivate'))
            ->icon($activate ? 'heroicon-o-check-circle' : 'heroicon-o-no-symbol')
            ->color($activate ? 'success' : 'danger')
            ->requiresConfirmation()
            ->deselectRecordsAfterCompletion()
            ->accessSelectedRecords()
            ->action(static function (Collection $records) use ($activate): void {
                if (!self::canAdjustInventory()) {
                    Notification::make()->title(__('You are not allowed to adjust inventory.'))->danger()->send();

                    return;
                }

                $bus = app(CommandBus::class);
                $changed = 0;
                foreach ($records as $record) {
                    if (!$record instanceof WarehouseLocationRecord || $record->active === $activate) {
                        continue;
                    }
                    $id = (string) $record->getKey();
                    $bus->dispatch($activate ? new ActivateLocation($id) : new DeactivateLocation($id));
                    $changed++;
                }

                Notification::make()
                    ->title($activate ? __('Locations activated') : __('Locations deactivated'))
                    ->body(__(':count location(s) updated.', ['count' => $changed]))
                    ->success()
                    ->send();
            });
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListWarehouseLocations::route('/'),
            'create' => CreateWarehouseLocation::route('/create'),
            'view' => ViewWarehouseLocation::route('/{record}'),
        ];
    }
}
