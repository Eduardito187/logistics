<?php

declare(strict_types=1);

namespace Logistics\Execution\Presentation\Filament\Resources;

use BackedEnum;
use Filament\Forms\Components\CheckboxList;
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
use Illuminate\Database\Eloquent\Model;
use Logistics\Execution\Domain\ValueObject\FailureResolution;
use Logistics\Execution\Infrastructure\Persistence\Eloquent\FailureReasonRecord;
use Logistics\Execution\Presentation\Filament\Resources\FailureReasonResource\Pages\CreateFailureReason;
use Logistics\Execution\Presentation\Filament\Resources\FailureReasonResource\Pages\EditFailureReason;
use Logistics\Execution\Presentation\Filament\Resources\FailureReasonResource\Pages\ListFailureReasons;
use Logistics\Shared\Presentation\Filament\Concerns\OfficeOnly;
use Logistics\Shared\Presentation\Filament\Concerns\PlainNavigationLabel;

/**
 * Administración del catálogo de motivos de entrega fallida.
 *
 * El admin crea, edita y desactiva motivos; también configura las resoluciones permitidas por
 * motivo (reprogramar, reintentar hoy, devolver al almacén) y la resolución por defecto que el
 * chofer ve preseleccionada en la app.
 */
final class FailureReasonResource extends Resource
{
    use OfficeOnly;
    use PlainNavigationLabel;

    protected static ?string $model = FailureReasonRecord::class;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-exclamation-triangle';

    // Fuera del menú global: el hogar de este recurso es el hub «Notifications & devices»
    // (NotificationsSettingsHub), que agrupa mensajería y catálogos de apoyo en tarjetas llanas.
    // (Reemplaza el viejo anidamiento bajo "Configuration".)
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getNavigationGroup(): string
    {
        return __('Settings');
    }

    public static function getNavigationParentItem(): string
    {
        return __('Configuration');
    }

    public static function getNavigationSort(): int
    {
        return 64;
    }

    public static function getModelLabel(): string
    {
        return __('Failure reason');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Failure reasons');
    }

    public static function getRecordTitle(?Model $record): ?string
    {
        return $record instanceof FailureReasonRecord ? $record->label : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Reason'))
                ->schema([
                    TextInput::make('code')
                        ->label(__('Code'))
                        ->helperText(__('Stable identifier for the app contract (auto-generated from label if left empty).'))
                        ->maxLength(60)
                        ->regex('/^[A-Z0-9_]+$/')
                        ->disabledOn('edit'),
                    TextInput::make('label')
                        ->label(__('Label'))
                        ->required()
                        ->maxLength(120),
                    Toggle::make('active')
                        ->label(__('Active'))
                        ->default(true),
                    TextInput::make('sort_order')
                        ->label(__('Sort order'))
                        ->numeric()
                        ->default(0),
                ])
                ->columns(2),

            Section::make(__('Driver requirements'))
                ->schema([
                    Toggle::make('requires_photo')
                        ->label(__('Requires photo')),
                    Toggle::make('requires_note')
                        ->label(__('Requires note')),
                    TextInput::make('note_label')
                        ->label(__('Note field label'))
                        ->helperText(__('Placeholder shown in the app when note is required.'))
                        ->maxLength(120),
                ])
                ->columns(3),

            Section::make(__('Failure resolution'))
                ->description(__('Which exit routes the driver can choose after selecting this reason.'))
                ->schema([
                    CheckboxList::make('allowed_resolutions')
                        ->label(__('Allowed resolutions'))
                        ->options(self::resolutionOptions()),
                    Select::make('default_resolution')
                        ->label(__('Default resolution'))
                        ->helperText(__('Pre-selected in the app. Must be one of the allowed resolutions.'))
                        ->options(self::resolutionOptions())
                        ->native(false),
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
                TextColumn::make('label')
                    ->label(__('Label'))
                    ->searchable()
                    ->sortable(),
                IconColumn::make('active')
                    ->label(__('Active'))
                    ->boolean()
                    ->sortable(),
                IconColumn::make('requires_photo')
                    ->label(__('Photo'))
                    ->boolean(),
                IconColumn::make('requires_note')
                    ->label(__('Note'))
                    ->boolean(),
                TextColumn::make('sort_order')
                    ->label(__('Order'))
                    ->sortable(),
                TextColumn::make('default_resolution')
                    ->label(__('Default resolution'))
                    ->formatStateUsing(static function (mixed $state): string {
                        if (!is_string($state) || $state === '') {
                            return '—';
                        }
                        $r = FailureResolution::tryFromLoose($state);

                        return $r !== null ? self::resolutionOptions()[$r->value] ?? $state : $state;
                    }),
            ])
            ->defaultSort('sort_order')
            ->filters([
                TernaryFilter::make('active')
                    ->label(__('Active')),
            ])
            ->emptyStateHeading(__('No failure reasons yet'))
            ->emptyStateDescription(__('Failure reasons explain why a delivery could not be completed. Add the reasons your drivers can choose from.'))
            ->emptyStateIcon('heroicon-o-exclamation-triangle');
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListFailureReasons::route('/'),
            'create' => CreateFailureReason::route('/create'),
            'edit' => EditFailureReason::route('/{record}/edit'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function resolutionOptions(): array
    {
        return [
            FailureResolution::Rescheduled->value => __('Reschedule'),
            FailureResolution::RetryToday->value => __('Retry today'),
            FailureResolution::ReturnToWarehouse->value => __('Return to warehouse'),
        ];
    }
}
