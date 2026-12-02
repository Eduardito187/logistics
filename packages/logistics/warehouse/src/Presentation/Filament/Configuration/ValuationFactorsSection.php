<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Filament\Configuration;

use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Logistics\Settings\Presentation\Filament\Configuration\ConfigurationSection;
use Logistics\Shared\Presentation\Filament\Concerns\ResolvesUserRoles;
use Logistics\Warehouse\Infrastructure\Settings\SettingsValuationFactorCatalog;

/**
 * Editor del catálogo CONFIGURABLE de factores de valorización (5.2), en la pantalla «Configuration». Cada
 * fila es una condición del activo (código + etiqueta) con su FACTOR fraccional (0.00 a 1.00): un teléfono
 * reparado = 0.5, devuelto en buen estado = 0.8, chatarra = 0.0.
 *
 * El factor se captura como ratio legible (0.00–1.00) pero se guarda en PUNTOS BÁSICOS enteros (10000 = 1.0)
 * bajo la clave `warehouse.valuation_factors`, versionada vía SetSetting. Nunca se guarda un float.
 *
 * Texto visible en INGLÉS (regla 5); comentarios en español (regla 6).
 */
final class ValuationFactorsSection extends ConfigurationSection
{
    use ResolvesUserRoles;

    public static function slug(): string
    {
        return 'warehouse-valuation-factors';
    }

    public static function tab(): string
    {
        return 'Warehouse';
    }

    public static function tabSort(): int
    {
        return 40;
    }

    public static function label(): string
    {
        return 'Valuation factors';
    }

    public static function canAccess(): bool
    {
        return self::authUserHasAnyRoleValue('admin', 'supervisor');
    }

    public function components(): array
    {
        return [
            Section::make(__('Valuation factors'))
                ->description(__('Fractional factor applied to a returned or repaired asset by condition (0.00 to 1.00). The adjusted value feeds warehouse liquidations.'))
                ->schema([
                    Repeater::make('factors')
                        ->label(__('Conditions'))
                        ->addActionLabel(__('Add condition'))
                        ->schema([
                            TextInput::make('code')
                                ->label(__('Condition code'))
                                ->helperText(__('Stable code, e.g. repaired, returned_good, scrap.'))
                                ->required()
                                ->maxLength(60),
                            TextInput::make('label')
                                ->label(__('Label'))
                                ->required()
                                ->maxLength(120),
                            TextInput::make('factor')
                                ->label(__('Factor (0.00 - 1.00)'))
                                ->numeric()
                                ->minValue(0)
                                ->maxValue(1)
                                ->step(0.01)
                                ->required(),
                        ])
                        ->columns(3)
                        ->reorderable()
                        ->itemLabel(fn (array $state): ?string => is_string($state['label'] ?? null) ? $state['label'] : null)
                        ->columnSpanFull(),
                ]),
        ];
    }

    public function state(): array
    {
        $rows = [];
        foreach (app(SettingsValuationFactorCatalog::class)->all() as $entry) {
            $rows[] = [
                'code' => $entry['code'],
                'label' => $entry['label'],
                'factor' => number_format($entry['factor_bp'] / 10000, 2, '.', ''),
            ];
        }

        return ['factors' => $rows];
    }

    public function save(array $data): void
    {
        $factors = $data['factors'] ?? [];

        $catalog = [];
        if (is_array($factors)) {
            foreach ($factors as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $code = self::str($row, 'code');
                if ($code === '') {
                    continue;
                }
                $label = self::str($row, 'label');
                // Ratio legible 0.00–1.00 → puntos básicos enteros (10000 = 1.0), acotado a [0, 10000].
                $ratio = (float) self::str($row, 'factor');
                $basisPoints = max(0, min(10000, (int) round($ratio * 10000)));

                // Keyed por código (array<string, mixed>): la última fila del mismo código gana.
                $catalog[$code] = [
                    'code' => $code,
                    'label' => $label !== '' ? $label : $code,
                    'factor_bp' => $basisPoints,
                ];
            }
        }

        $this->publish(SettingsValuationFactorCatalog::SETTING_KEY, $catalog);
    }
}
