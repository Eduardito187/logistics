<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Filament\Resources;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Logistics\Shared\Presentation\Filament\Concerns\PlainNavigationLabel;
use Logistics\Warehouse\Application\Command\ConfirmWarehouseLiquidation\ConfirmWarehouseLiquidation;
use Logistics\Warehouse\Application\Command\CreateWarehouseLiquidation\CreateWarehouseLiquidation;
use Logistics\Warehouse\Application\Query\GetWarehouseLiquidation\GetWarehouseLiquidation;
use Logistics\Warehouse\Application\ReadModel\WarehouseLiquidationDetailView;
use Logistics\Warehouse\Domain\Exception\WarehouseException;
use Logistics\Warehouse\Infrastructure\Persistence\Eloquent\Model\WarehouseLiquidationRecord;
use Logistics\Warehouse\Presentation\Filament\Resources\WarehouseLiquidationResource\Pages\ListWarehouseLiquidations;
use Logistics\Warehouse\Presentation\Filament\Resources\WarehouseLiquidationResource\Pages\ViewWarehouseLiquidation;
use Logistics\Warehouse\Presentation\Filament\Support\WarehouseNodeNames;
use Logistics\Warehouse\Presentation\Filament\Support\WarehouseProductNames;

/**
 * Liquidaciones de bodega del WMS propio (OLA 5.2): agrupan reingresos valorizados de un nodo y período con
 * su valor total ajustado. Vista sobre WarehouseLiquidationRecord (proyección de lectura). Crear y confirmar
 * NO escriben el record directo: despachan comandos al CommandBus CQRS (respetan el dominio y el outbox).
 *
 * Grupo Network (regla de 5 grupos fijos). Texto visible en inglés (regla 5); comentarios en español
 * (regla 6). Sin UUID visible: el nodo se muestra y se elige por su nombre; los productos, «Nombre (SKU)».
 *
 * @extends resource<WarehouseLiquidationRecord>
 */
final class WarehouseLiquidationResource extends Resource
{
    use OfficeOnly;
    use PlainNavigationLabel;

    protected static ?string $model = WarehouseLiquidationRecord::class;

    protected static ?string $recordTitleAttribute = 'reference';

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-calculator';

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
        return 40;
    }

    public static function getModelLabel(): string
    {
        return __('Warehouse liquidation');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Warehouse liquidations');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('reference')
                    ->label(__('Reference'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('node_id')
                    ->label(__('Node'))
                    ->formatStateUsing(static fn (string $state): string => WarehouseNodeNames::label($state)),
                TextColumn::make('period_start')
                    ->label(__('Period'))
                    ->formatStateUsing(static fn (string $state, WarehouseLiquidationRecord $record): string => $state.' – '.$record->period_end),
                TextColumn::make('item_count')
                    ->label(__('Items'))
                    ->sortable(),
                TextColumn::make('total_value_cents')
                    ->label(__('Total value'))
                    ->formatStateUsing(static fn (int $state, WarehouseLiquidationRecord $record): string => self::money($state, $record->currency)),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(static fn (string $state): string => $state === 'confirmed' ? __('Confirmed') : __('Open'))
                    ->color(static fn (string $state): string => $state === 'confirmed' ? 'success' : 'warning'),
            ])
            ->defaultSort('id', 'desc')
            ->deferLoading()
            ->paginationPageOptions([25, 50, 100])
            ->recordActions([
                ViewAction::make(),
                self::confirmAction(),
            ])
            ->emptyStateHeading(__('No liquidations yet'))
            ->emptyStateDescription(__('A liquidation sums up the valued items returned to a warehouse over a period. Create one to start a new count.'))
            ->emptyStateIcon('heroicon-o-calculator');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Liquidation'))
                ->schema([
                    TextEntry::make('reference')->label(__('Reference')),
                    TextEntry::make('node_id')
                        ->label(__('Node'))
                        ->formatStateUsing(static fn (string $state): string => WarehouseNodeNames::label($state)),
                    TextEntry::make('period_start')
                        ->label(__('Period'))
                        ->formatStateUsing(static fn (string $state, WarehouseLiquidationRecord $record): string => $state.' – '.$record->period_end),
                    TextEntry::make('item_count')->label(__('Items')),
                    TextEntry::make('total_value_cents')
                        ->label(__('Total value'))
                        ->formatStateUsing(static fn (int $state, WarehouseLiquidationRecord $record): string => self::money($state, $record->currency)),
                    TextEntry::make('status')
                        ->label(__('Status'))
                        ->badge()
                        ->formatStateUsing(static fn (string $state): string => $state === 'confirmed' ? __('Confirmed') : __('Open'))
                        ->color(static fn (string $state): string => $state === 'confirmed' ? 'success' : 'warning'),
                ])
                ->columns(2),
            Section::make(__('Valued reentries'))
                ->schema([
                    ViewEntry::make('reentries')
                        ->hiddenLabel()
                        ->view('logistics-warehouse::filament.liquidation-reentries')
                        ->columnSpanFull(),
                ]),
        ]);
    }

    /**
     * Acción de cabecera «Create liquidation»: despacha CreateWarehouseLiquidation al bus (consume los
     * reingresos pendientes del nodo y período).
     */
    public static function createLiquidationAction(): Action
    {
        return Action::make('create_liquidation')
            ->label(__('Create liquidation'))
            ->icon('heroicon-o-plus-circle')
            ->modalHeading(__('Create a warehouse liquidation'))
            ->modalDescription(__('Group the pending valued reentries of a node and period into a liquidation.'))
            ->schema([
                Select::make('node_id')
                    ->label(__('Node'))
                    ->options(WarehouseNodeNames::map())
                    ->searchable()
                    ->required()
                    ->native(false),
                TextInput::make('reference')
                    ->label(__('Reference'))
                    ->required()
                    ->maxLength(64),
                DatePicker::make('period_start')
                    ->label(__('Period start'))
                    ->required()
                    ->native(false),
                DatePicker::make('period_end')
                    ->label(__('Period end'))
                    ->required()
                    ->native(false)
                    ->afterOrEqual('period_start'),
            ])
            ->action(static function (array $data): void {
                try {
                    app(CommandBus::class)->dispatch(new CreateWarehouseLiquidation(
                        nodeId: (string) $data['node_id'],
                        reference: (string) $data['reference'],
                        periodStart: (string) $data['period_start'],
                        periodEnd: (string) $data['period_end'],
                    ));
                } catch (WarehouseException $exception) {
                    Notification::make()
                        ->title(__('Could not create liquidation'))
                        ->body($exception->getMessage())
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title(__('Liquidation created'))
                    ->success()
                    ->send();
            });
    }

    /**
     * Acción por fila «Confirm»: cierra contablemente una liquidación abierta.
     */
    private static function confirmAction(): Action
    {
        return Action::make('confirm')
            ->label(__('Confirm'))
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading(__('Confirm liquidation'))
            ->modalDescription(__('The liquidation will be closed. This cannot be undone.'))
            ->visible(static fn (WarehouseLiquidationRecord $record): bool => $record->status !== 'confirmed')
            ->action(static function (WarehouseLiquidationRecord $record): void {
                app(CommandBus::class)->dispatch(new ConfirmWarehouseLiquidation((string) $record->getKey()));

                Notification::make()
                    ->title(__('Liquidation confirmed'))
                    ->success()
                    ->send();
            });
    }

    /**
     * Reingresos valorizados consumidos por una liquidación, ya preparados para la vista: el producto SIEMPRE
     * como «Nombre (SKU)», el factor como ratio legible y el valor como importe con moneda. La consulta se
     * resuelve acá (no en la vista) para no meter lógica de datos en el Blade.
     *
     * @return list<array{product: string, quantity: int, condition: string, factor: string, adjusted: string}>
     */
    public static function reentriesFor(WarehouseLiquidationRecord $record): array
    {
        /** @var WarehouseLiquidationDetailView|null $detail */
        $detail = app(QueryBus::class)->ask(new GetWarehouseLiquidation((string) $record->getKey()));
        if ($detail === null) {
            return [];
        }

        $rows = [];
        foreach ($detail->reentries as $reentry) {
            $rows[] = [
                'product' => WarehouseProductNames::label($reentry->sku),
                'quantity' => $reentry->quantity,
                'condition' => $reentry->conditionCode,
                'factor' => number_format($reentry->factorBasisPoints / 10000, 2, '.', ''),
                'adjusted' => self::money($reentry->adjustedValueCents, $reentry->currency),
            ];
        }

        return $rows;
    }

    /**
     * Formatea centavos enteros como importe legible con su moneda (p. ej. "BOB 100.00").
     */
    private static function money(int $cents, string $currency): string
    {
        return $currency.' '.number_format($cents / 100, 2, '.', ',');
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListWarehouseLiquidations::route('/'),
            'view' => ViewWarehouseLiquidation::route('/{record}'),
        ];
    }
}
