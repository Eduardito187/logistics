<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Features\FeatureFlags;
use App\Filament\Resources\FeatureFlagResource\Pages\CreateFeatureFlag;
use App\Filament\Resources\FeatureFlagResource\Pages\EditFeatureFlag;
use App\Filament\Resources\FeatureFlagResource\Pages\ListFeatureFlags;
use App\Models\FeatureFlag;
use BackedEnum;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Logistics\Shared\Presentation\Filament\Concerns\ResolvesUserRoles;

/**
 * Admin de feature flags runtime (ADR 013): el administrador enciende/apaga interruptores de producto EN
 * CALIENTE (sin deploy) y ajusta su despliegue por porcentaje (0–100). El cambio surte efecto de inmediato
 * (guardar invalida la caché del servicio {@see FeatureFlags}).
 *
 * Solo ADMIN: los flags cambian el comportamiento de runtime; no es gestión operativa de oficina. Sin
 * UUIDs visibles (la clave es `name`, legible). Todo texto visible en inglés (regla 5 del proyecto).
 *
 * @extends resource<FeatureFlag>
 */
final class FeatureFlagResource extends Resource
{
    use ResolvesUserRoles;

    protected static ?string $model = FeatureFlag::class;

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-flag';

    // Fuera del menú lateral (rediseño: solo hubs en la barra): accesible por el buscador ⌘K y desde el
    // hub de plataforma. Vive en «Settings» junto al resto de la configuración de plataforma.
    protected static bool $shouldRegisterNavigation = false;

    // Flags de runtime: solo el administrador (no la oficina en general).
    public static function canAccess(): bool
    {
        return self::authUserHasAnyRoleValue('admin');
    }

    public static function getNavigationGroup(): string
    {
        return __('Settings');
    }

    public static function getNavigationLabel(): string
    {
        return __('Feature flags');
    }

    public static function getModelLabel(): string
    {
        return __('feature flag');
    }

    public static function getPluralModelLabel(): string
    {
        return __('feature flags');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label(__('Name'))
                ->required()
                ->maxLength(255)
                ->unique(ignoreRecord: true)
                ->disabledOn('edit')
                ->helperText(__('Stable identifier read by the code (e.g. demand_forecast). Cannot be changed after creation.')),
            Toggle::make('enabled')
                ->label(__('Enabled'))
                ->helperText(__('Master switch. When off, the flag is off for everyone regardless of rollout.')),
            TextInput::make('rollout_percentage')
                ->label(__('Rollout percentage'))
                ->numeric()
                ->default(0)
                ->minValue(0)
                ->maxValue(100)
                ->required()
                ->suffix('%')
                ->helperText(__('0 = nobody, 100 = everyone, 1–99 = a stable share of scope keys. Only applies when enabled.')),
            Textarea::make('description')
                ->label(__('Description'))
                ->maxLength(255)
                ->rows(2)
                ->helperText(__('What this flag controls. For operators only.')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label(__('Name'))
                    ->searchable()
                    ->sortable(),
                IconColumn::make('enabled')
                    ->label(__('Enabled'))
                    ->boolean(),
                TextColumn::make('rollout_percentage')
                    ->label(__('Rollout'))
                    ->formatStateUsing(static fn (int $state): string => $state.'%')
                    ->sortable(),
                TextColumn::make('description')
                    ->label(__('Description'))
                    ->placeholder('—')
                    ->limit(60)
                    ->tooltip(static fn (?string $state): ?string => $state)
                    ->toggleable(),
                TextColumn::make('updated_at')
                    ->label(__('Updated at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(),
            ])
            ->emptyStateHeading(__('No feature flags'))
            ->emptyStateDescription(__('Feature flags let you turn product behavior on or off at runtime, with a percentage rollout, without a deploy.'))
            ->emptyStateIcon('heroicon-o-flag');
    }

    /**
     * @return array<string, mixed>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListFeatureFlags::route('/'),
            'create' => CreateFeatureFlag::route('/create'),
            'edit' => EditFeatureFlag::route('/{record}/edit'),
        ];
    }
}
