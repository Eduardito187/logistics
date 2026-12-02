<?php

declare(strict_types=1);

namespace Logistics\Capacity\Presentation\Filament\Configuration;

use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Components\Section;
use Logistics\Capacity\Domain\ValueObject\ServiceShift;
use Logistics\Capacity\Domain\ValueObject\ServiceShiftId;
use Logistics\Capacity\Domain\ValueObject\ShiftScope;
use Logistics\Capacity\Domain\ValueObject\TimeSlot;
use Logistics\Capacity\Infrastructure\Settings\SettingsShiftCatalog;
use Logistics\Capacity\Presentation\Filament\Support\MunicipalityOptions;
use Logistics\Settings\Application\Query\GetSetting\GetSettingQuery;
use Logistics\Settings\Presentation\Filament\Configuration\ConfigurationSection;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Presentation\Filament\Concerns\ResolvesUserRoles;

/**
 * Editor del catálogo de turnos de servicio por municipio, en la pantalla «Configuration». Cada fila es un
 * municipio (select buscable con datos reales, nunca el UUID a la vista) con sus turnos (nombre + ventana
 * HH:MM–HH:MM). El VO {@see ServiceShift} valida cada turno antes de publicar; se guarda todo el catálogo
 * del ámbito bajo UNA clave versionada vía SetSetting.
 *
 * Las subclases fijan el ámbito ({@see ShiftScope}): entregas (flota propia) o transportadoras.
 */
abstract class ServiceShiftsSection extends ConfigurationSection
{
    use ResolvesUserRoles;

    /** Ámbito del catálogo que edita esta sección. */
    abstract protected static function scope(): ShiftScope;

    public static function tab(): string
    {
        return 'Capacity';
    }

    public static function tabSort(): int
    {
        return 30;
    }

    public static function canAccess(): bool
    {
        return self::authUserHasAnyRoleValue('admin', 'supervisor');
    }

    public function components(): array
    {
        return [
            Section::make(__(static::label()))
                ->description(__('Service shifts offered per municipality. Each shift has a name and a time window.'))
                ->schema([
                    Repeater::make('municipalities')
                        ->label(__('Municipalities'))
                        ->addActionLabel(__('Add municipality'))
                        ->schema([
                            Select::make('municipality_id')
                                ->label(self::scoped('Municipality'))
                                ->native(false)
                                ->searchable()
                                ->required()
                                ->distinct()
                                ->options(MunicipalityOptions::all()),
                            Repeater::make('shifts')
                                ->label(__('Shifts'))
                                ->addActionLabel(__('Add shift'))
                                ->schema([
                                    Hidden::make('id'),
                                    TextInput::make('name')
                                        ->label(__('Name'))
                                        ->required()
                                        ->maxLength(60),
                                    TimePicker::make('starts_at')
                                        ->label(__('Starts at'))
                                        ->seconds(false)
                                        ->required(),
                                    TimePicker::make('ends_at')
                                        ->label(__('Ends at'))
                                        ->seconds(false)
                                        ->after('starts_at')
                                        ->required(),
                                ])
                                ->columns(3)
                                ->reorderable()
                                ->itemLabel(fn (array $state): ?string => is_string($state['name'] ?? null) ? $state['name'] : null)
                                ->columnSpanFull(),
                        ])
                        ->itemLabel(fn (array $state): ?string => MunicipalityOptions::labelFor(
                            is_string($state['municipality_id'] ?? null) ? $state['municipality_id'] : null,
                        ))
                        ->columnSpanFull(),
                ]),
        ];
    }

    public function state(): array
    {
        $rows = [];
        foreach ($this->rawCatalog() as $municipalityId => $shifts) {
            if (!is_array($shifts)) {
                continue;
            }

            $rows[] = [
                'municipality_id' => (string) $municipalityId,
                'shifts' => self::shiftRows($shifts),
            ];
        }

        return ['municipalities' => $rows];
    }

    public function save(array $data): void
    {
        $municipalities = $data['municipalities'] ?? [];

        $catalog = [];
        if (is_array($municipalities)) {
            foreach ($municipalities as $row) {
                if (!is_array($row)) {
                    continue;
                }

                $municipalityId = self::str($row, 'municipality_id');
                if ($municipalityId === '') {
                    continue;
                }

                // El último registro del mismo municipio gana (el select `distinct` evita duplicados en la UI).
                $catalog[$municipalityId] = self::shiftsPayload($row['shifts'] ?? []);
            }
        }

        // El VO ServiceShift ya validó cada turno dentro de shiftsPayload (lanza CapacityException,
        // que la página muestra sin guardar). Se publica todo el catálogo del ámbito como una versión nueva.
        $this->publish(SettingsShiftCatalog::keyFor(static::scope()), $catalog);
    }

    /**
     * Catálogo vigente (mapa `municipioId => list<array>`) leído por el lado de consulta de settings.
     *
     * @return array<string, mixed>
     */
    private function rawCatalog(): array
    {
        /** @var mixed $value */
        $value = app(QueryBus::class)->ask(new GetSettingQuery(SettingsShiftCatalog::keyFor(static::scope())));

        if (is_array($value)) {
            /** @var array<string, mixed> $value */
            return $value;
        }

        return [];
    }

    /**
     * Filas del formulario (id/name/starts_at/ends_at) a partir de la forma primitiva guardada.
     *
     * @param  array<int|string, mixed>                                                  $shifts
     * @return list<array{id: string, name: string, starts_at: string, ends_at: string}>
     */
    private static function shiftRows(array $shifts): array
    {
        $rows = [];
        foreach ($shifts as $shift) {
            if (!is_array($shift)) {
                continue;
            }

            $rows[] = [
                'id' => self::str($shift, 'id'),
                'name' => self::str($shift, 'name'),
                'starts_at' => self::str($shift, 'start'),
                'ends_at' => self::str($shift, 'end'),
            ];
        }

        return $rows;
    }

    /**
     * Forma primitiva validada de los turnos de un municipio, generando id a los nuevos.
     *
     * @return list<array{id: string, name: string, start: string, end: string}>
     */
    private static function shiftsPayload(mixed $shifts): array
    {
        if (!is_array($shifts)) {
            return [];
        }

        $payload = [];
        foreach ($shifts as $row) {
            if (!is_array($row)) {
                continue;
            }

            $id = self::str($row, 'id');
            if ($id === '') {
                $id = ServiceShiftId::generate()->toString();
            }

            $window = TimeSlot::fromString(self::hhmm(self::str($row, 'starts_at')).'-'.self::hhmm(self::str($row, 'ends_at')));

            $payload[] = ServiceShift::create($id, self::str($row, 'name'), $window)->toArray();
        }

        return $payload;
    }

    /** "HH:MM" o "HH:MM:SS" → "HH:MM" (lo que entrega el TimePicker, normalizado para el VO TimeSlot). */
    private static function hhmm(string $time): string
    {
        [$hours, $minutes] = array_map('intval', array_pad(explode(':', $time), 2, '0'));

        return sprintf('%02d:%02d', $hours, $minutes);
    }
}
