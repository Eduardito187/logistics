<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Filament\Resources;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Logistics\Replenishment\Infrastructure\Persistence\Eloquent\Model\ReorderRuleRecord;
use Logistics\Replenishment\Presentation\Filament\Resources\ReorderRuleResource\Pages\CreateReorderRule;
use Logistics\Replenishment\Presentation\Filament\Resources\ReorderRuleResource\Pages\EditReorderRule;
use Logistics\Replenishment\Presentation\Filament\Resources\ReorderRuleResource\Pages\ListReorderRules;
use Logistics\Replenishment\Presentation\Filament\Support\ReplenishmentReadNames;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Logistics\Shared\Presentation\Filament\Concerns\PlainNavigationLabel;

/**
 * Admin de REGLAS DE PUNTO DE REORDEN (B3): umbral por SKU×nodo que dispara la auto-reposición. Es
 * configuración, así que el CRUD es Eloquent directo (no un agregado con ciclo de vida). La corrida
 * automática (`logistics:replenishment:auto-reorder`) lee estas reglas y propone borradores.
 *
 * Sin UUID visible: el producto se elige por un select buscable «Nombre (SKU)» y los nodos (a reponer y de
 * origen) por nombre; el valor almacenado del producto es el SKU, nunca un UUID.
 */
final class ReorderRuleResource extends Resource
{
    use OfficeOnly;
    use PlainNavigationLabel;

    protected static ?string $model = ReorderRuleRecord::class;

    protected static ?string $recordTitleAttribute = 'sku';

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-adjustments-horizontal';

    public static function getNavigationGroup(): string
    {
        return __('Move goods');
    }

    public static function getNavigationSort(): int
    {
        return 46;
    }

    public static function getModelLabel(): string
    {
        return __('Reorder rule');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Reorder rules');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Reorder rule'))
                ->description(__('When available stock at the node drops to the reorder point, stock is replenished up to the target level.'))
                ->schema([
                    Select::make('sku')
                        ->label(__('Product'))
                        ->getSearchResultsUsing(static fn (string $search): array => ReplenishmentReadNames::searchProducts($search))
                        ->getOptionLabelUsing(static fn (?string $value): string => ReplenishmentReadNames::productOptionLabel((string) $value))
                        ->searchable()
                        ->native(false)
                        ->required(),
                    Select::make('node_id')
                        ->label(__('Node to restock'))
                        ->options(static fn (): array => ReplenishmentReadNames::nodeMap())
                        ->searchable()
                        ->native(false)
                        ->required(),
                    TextInput::make('reorder_point')
                        ->label(__('Reorder point (min)'))
                        ->helperText(__('At or below this available quantity, the node is replenished.'))
                        ->numeric()
                        ->minValue(0)
                        ->required(),
                    TextInput::make('reorder_up_to')
                        ->label(__('Target level (max)'))
                        ->helperText(__('Stock is topped up to this level; the suggested quantity is target minus available.'))
                        ->numeric()
                        ->minValue(1)
                        ->gt('reorder_point')
                        ->required(),
                    Select::make('origin_node_id')
                        ->label(__('Origin node'))
                        ->helperText(__('Where replenishment ships from. Leave empty to use the default distribution center.'))
                        ->options(static fn (): array => ReplenishmentReadNames::nodeMap())
                        ->searchable()
                        ->native(false),
                    Toggle::make('active')
                        ->label(__('Active'))
                        ->default(true),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sku')
                    ->label(__('Product'))
                    ->formatStateUsing(static fn (string $state): string => ReplenishmentReadNames::productOptionLabel($state))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('node_id')
                    ->label(__('Node to restock'))
                    ->formatStateUsing(static fn (string $state): string => ReplenishmentReadNames::nodeLabel($state)),
                TextColumn::make('reorder_point')
                    ->label(__('Reorder point'))
                    ->numeric()
                    ->sortable(),
                TextColumn::make('reorder_up_to')
                    ->label(__('Target level'))
                    ->numeric()
                    ->sortable(),
                TextColumn::make('origin_node_id')
                    ->label(__('Origin node'))
                    ->formatStateUsing(static fn (?string $state): string => $state !== null && $state !== '' ? ReplenishmentReadNames::nodeLabel($state) : __('Default')),
                IconColumn::make('active')
                    ->label(__('Active'))
                    ->boolean(),
            ])
            ->filters([
                TernaryFilter::make('active')
                    ->label(__('Active')),
            ])
            ->emptyStateHeading(__('No reorder rules yet'))
            ->emptyStateDescription(__('Reorder rules keep nodes stocked automatically: set a minimum and a target per product and node, and the system drafts supply orders when stock runs low.'))
            ->emptyStateIcon('heroicon-o-adjustments-horizontal');
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListReorderRules::route('/'),
            'create' => CreateReorderRule::route('/create'),
            'edit' => EditReorderRule::route('/{record}/edit'),
        ];
    }
}
