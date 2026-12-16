<?php

declare(strict_types=1);

namespace Logistics\Procurement\Presentation\Filament\Resources;

use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Logistics\Procurement\Application\Command\ActivateSupplier\ActivateSupplier;
use Logistics\Procurement\Application\Command\SuspendSupplier\SuspendSupplier;
use Logistics\Procurement\Infrastructure\Persistence\Eloquent\Model\SupplierRecord;
use Logistics\Procurement\Presentation\Filament\Resources\SupplierResource\Pages\CreateSupplier;
use Logistics\Procurement\Presentation\Filament\Resources\SupplierResource\Pages\EditSupplier;
use Logistics\Procurement\Presentation\Filament\Resources\SupplierResource\Pages\ListSuppliers;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Logistics\Shared\Presentation\Filament\Concerns\PlainNavigationLabel;

/**
 * Admin de proveedores (compras). Filament se apoya en SupplierRecord como proyección de lectura; TODA
 * mutación de negocio (alta, actualización, suspensión, activación) se hace por el CommandBus CQRS, nunca
 * escribiendo el record directo (respeta invariantes + outbox).
 *
 * Texto visible en inglés (regla 5); comentarios en español (regla 6). Sin UUID visible: el título del
 * registro es la razón social.
 */
final class SupplierResource extends Resource
{
    use OfficeOnly;
    use PlainNavigationLabel;

    protected static ?string $model = SupplierRecord::class;

    protected static ?string $recordTitleAttribute = 'legal_name';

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
        return 40;
    }

    public static function getModelLabel(): string
    {
        return __('Supplier');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Suppliers');
    }

    /**
     * Formulario de alta/edición. El NIT no se edita (clave natural): solo lectura al editar.
     */
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('legal_name')
                ->label(__('Legal name'))
                ->required()
                ->maxLength(255),
            TextInput::make('tax_id')
                ->label(__('Tax ID'))
                ->required()
                ->maxLength(64)
                ->disabledOn('edit'),
            TextInput::make('country')
                ->label(__('Country (ISO-2)'))
                ->required()
                ->maxLength(2)
                ->default('BO'),
            TextInput::make('currency')
                ->label(__('Currency (ISO-3)'))
                ->required()
                ->maxLength(3)
                ->default('BOB'),
            Select::make('default_incoterm')
                ->label(__('Default incoterm'))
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
            TextInput::make('contact_name')
                ->label(__('Contact name'))
                ->required()
                ->maxLength(255),
            TextInput::make('contact_email')
                ->label(__('Contact email'))
                ->email()
                ->required()
                ->maxLength(255),
            TextInput::make('contact_phone')
                ->label(__('Contact phone'))
                ->tel()
                ->maxLength(32),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('legal_name')
                    ->label(__('Legal name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('tax_id')
                    ->label(__('Tax ID'))
                    ->searchable(),
                TextColumn::make('country')
                    ->label(__('Country')),
                TextColumn::make('currency')
                    ->label(__('Currency')),
                TextColumn::make('default_incoterm')
                    ->label(__('Incoterm')),
                TextColumn::make('contact_email')
                    ->label(__('Contact email'))
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->color(static fn (string $state): string => self::statusColor($state))
                    ->formatStateUsing(static fn (string $state): string => __(ucfirst($state))),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Status'))
                    ->options([
                        'active' => __('Active'),
                        'suspended' => __('Suspended'),
                    ])
                    ->native(false),
            ])
            ->emptyStateHeading(__('No suppliers yet'))
            ->emptyStateDescription(__('Suppliers are the companies you buy goods from. Add the first supplier to start purchasing.'))
            ->emptyStateIcon('heroicon-o-truck')
            ->recordActions([
                EditAction::make(),
                // Suspender: despacha SuspendSupplier al bus. Visible si no está suspendido.
                Action::make('suspend')
                    ->label(__('Suspend'))
                    ->icon('heroicon-o-no-symbol')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(__('Suspend supplier'))
                    ->modalDescription(__('The supplier will be blocked until reactivated.'))
                    ->visible(static fn (SupplierRecord $record): bool => $record->status !== 'suspended')
                    ->action(static function (SupplierRecord $record): void {
                        app(CommandBus::class)->dispatch(new SuspendSupplier((string) $record->getKey()));
                        Notification::make()->title(__('Supplier suspended'))->success()->send();
                    }),
                // Activar: despacha ActivateSupplier al bus. Visible si no está activo.
                Action::make('activate')
                    ->label(__('Activate'))
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading(__('Activate supplier'))
                    ->modalDescription(__('The supplier will be enabled to operate.'))
                    ->visible(static fn (SupplierRecord $record): bool => $record->status !== 'active')
                    ->action(static function (SupplierRecord $record): void {
                        app(CommandBus::class)->dispatch(new ActivateSupplier((string) $record->getKey()));
                        Notification::make()->title(__('Supplier activated'))->success()->send();
                    }),
            ]);
    }

    /**
     * Color del badge de estado del proveedor.
     */
    private static function statusColor(string $state): string
    {
        return match ($state) {
            'active' => 'success',
            'suspended' => 'danger',
            default => 'gray',
        };
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListSuppliers::route('/'),
            'create' => CreateSupplier::route('/create'),
            'edit' => EditSupplier::route('/{record}/edit'),
        ];
    }
}
