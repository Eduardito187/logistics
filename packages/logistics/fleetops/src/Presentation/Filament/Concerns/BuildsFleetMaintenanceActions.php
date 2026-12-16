<?php

declare(strict_types=1);

namespace Logistics\FleetOps\Presentation\Filament\Concerns;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Cache;
use Logistics\FleetOps\Application\Command\RecordOdometer\RecordOdometer;
use Logistics\FleetOps\Application\Command\ScheduleMaintenance\ScheduleMaintenance;
use Logistics\FleetOps\Domain\ValueObject\MaintenanceType;
use Logistics\FleetOps\Domain\ValueObject\OdometerSource;
use Logistics\FleetOps\Presentation\Filament\Pages\FleetCostDashboard;
use Logistics\FleetOps\Presentation\Filament\Support\VehiclePlates;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Piezas COMPARTIDAS de las dos acciones transaccionales de flota —agendar mantenimiento y registrar
 * odómetro— para que vivan en UN solo lugar y las reutilicen tanto el cockpit {@see FleetCostDashboard}
 * (acciones de cabecera, para cualquier vehículo) como las tablas Filament anidadas de excepciones
 * (acciones por fila, con el vehículo precargado). Así el formulario y el despacho del comando CQRS no se
 * duplican entre la página y los componentes.
 *
 * El trait expone SOLO el esquema del formulario y el handler que despacha el comando al CommandBus; cada
 * consumidor arma su `Action` (cabecera o fila) y precarga el vehículo desde su propio contexto
 * (`$arguments` de la cabecera o el `$record` de la fila). Texto visible en inglés (regla 5).
 */
trait BuildsFleetMaintenanceActions
{
    /**
     * Esquema del formulario de «Schedule maintenance order» (idéntico en la cabecera y en la fila).
     *
     * @return list<\Filament\Forms\Components\Field>
     */
    protected function maintenanceFormSchema(): array
    {
        return [
            Select::make('vehicle_id')
                ->label(__('Vehicle'))
                ->native(false)
                ->searchable()
                ->required()
                ->getSearchResultsUsing(static fn (string $search): array => VehiclePlates::search($search))
                ->getOptionLabelUsing(static fn (string $value): ?string => VehiclePlates::label($value)),
            Select::make('type')
                ->label(__('Type'))
                ->options(self::maintenanceTypeOptions())
                ->native(false)
                ->default(MaintenanceType::Preventive->value)
                ->required(),
            TextInput::make('odometer_km')
                ->label(__('Odometer'))
                ->numeric()
                ->minValue(0),
            TextInput::make('workshop')
                ->label(__('Workshop'))
                ->maxLength(255),
            DateTimePicker::make('scheduled_at')
                ->label(__('Scheduled at'))
                ->native(false)
                ->seconds(false)
                ->default(now())
                ->required(),
            TextInput::make('note')
                ->label(__('Note'))
                ->maxLength(255),
        ];
    }

    /**
     * Despacha el comando CQRS ScheduleMaintenance con los datos del formulario y avisa al usuario.
     *
     * @param array<string, mixed> $data
     */
    protected function dispatchScheduleMaintenance(array $data): void
    {
        app(CommandBus::class)->dispatch(new ScheduleMaintenance(
            vehicleId: (string) $data['vehicle_id'],
            type: (string) $data['type'],
            odometerKm: is_numeric($data['odometer_km'] ?? null) ? (int) $data['odometer_km'] : null,
            workshop: self::nullableString($data['workshop'] ?? null),
            scheduledAt: (string) $data['scheduled_at'],
            note: self::nullableString($data['note'] ?? null),
        ));

        Notification::make()
            ->title(__('Maintenance scheduled'))
            ->success()
            ->send();
    }

    /**
     * Esquema del formulario de «Record odometer reading» (idéntico en la cabecera y en la fila).
     *
     * @return list<\Filament\Forms\Components\Field>
     */
    protected function odometerFormSchema(): array
    {
        return [
            Select::make('vehicle_id')
                ->label(__('Vehicle'))
                ->native(false)
                ->searchable()
                ->required()
                ->getSearchResultsUsing(static fn (string $search): array => VehiclePlates::search($search))
                ->getOptionLabelUsing(static fn (string $value): ?string => VehiclePlates::label($value)),
            TextInput::make('km')
                ->label(__('Odometer'))
                ->numeric()
                ->minValue(0)
                ->required(),
            DateTimePicker::make('read_at')
                ->label(__('Read at'))
                ->native(false)
                ->seconds(false)
                ->default(now())
                ->required(),
            TextInput::make('note')
                ->label(__('Note'))
                ->maxLength(255),
        ];
    }

    /**
     * Despacha el comando CQRS RecordOdometer, invalida la proyección cacheada de "últimas lecturas" (para
     * que el vehículo recién leído deje de figurar como atrasado en el próximo render) y avisa al usuario.
     *
     * @param array<string, mixed> $data
     */
    protected function dispatchRecordOdometer(array $data): void
    {
        app(CommandBus::class)->dispatch(new RecordOdometer(
            vehicleId: (string) $data['vehicle_id'],
            km: (int) $data['km'],
            source: OdometerSource::Manual->value,
            readAt: (string) $data['read_at'],
            note: self::nullableString($data['note'] ?? null),
        ));

        Cache::forget(FleetCostDashboard::LAST_READS_CACHE_KEY);

        Notification::make()
            ->title(__('Odometer recorded'))
            ->success()
            ->send();
    }

    /**
     * Opciones valor→etiqueta de los tipos de mantenimiento (texto en inglés desde el enum).
     *
     * @return array<string, string>
     */
    private static function maintenanceTypeOptions(): array
    {
        $options = [];
        foreach (MaintenanceType::cases() as $case) {
            $options[$case->value] = __($case->label());
        }

        return $options;
    }

    /**
     * Vehículo precargado desde una fila de excepción (argumento de `mountAction`), solo si es un vehículo
     * conocido; cualquier otro valor se descarta y el usuario lo elige en el select buscable.
     *
     * @param array<string, mixed> $arguments
     */
    protected static function vehicleArgument(array $arguments): ?string
    {
        $vehicleId = $arguments['vehicle_id'] ?? null;

        return is_string($vehicleId) && VehiclePlates::label($vehicleId) !== null ? $vehicleId : null;
    }

    /**
     * Normaliza un campo de texto opcional del formulario a string no vacío o null.
     */
    private static function nullableString(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value !== '' ? $value : null;
    }
}
