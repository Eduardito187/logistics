<?php

declare(strict_types=1);

use Logistics\Capacity\Application\Query\ListServiceShifts\ListServiceShiftsQuery;
use Logistics\Capacity\Application\ReadModel\ShiftView;
use Logistics\Capacity\Domain\ValueObject\ShiftScope;
use Logistics\Capacity\Infrastructure\Settings\SettingsShiftCatalog;
use Logistics\Settings\Application\Command\SetSetting\SetSettingCommand;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Cobertura del query handler ListServiceShifts (Patrón C del brief): catálogo de turnos de servicio por
 * municipio/ámbito leído de la configuración versionada de settings. Camino vacío (sin versión publicada =>
 * lista vacía) y camino poblado (turnos ordenados por hora de inicio). Corre contra logistics_test; skip
 * sin PostgreSQL.
 */
beforeEach(function (): void {})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('devuelve lista vacía cuando el ámbito no tiene turnos publicados', function (): void {
    $municipality = Uuid::generate()->value;

    $views = app(QueryBus::class)->ask(new ListServiceShiftsQuery($municipality, 'delivery'));

    expect($views)->toBe([]);
});

it('devuelve los turnos del municipio ordenados por hora de inicio', function (): void {
    $municipality = Uuid::generate()->value;

    // Se publican dos turnos DESORDENADOS a propósito: el handler debe devolverlos por start ascendente.
    app(CommandBus::class)->dispatch(new SetSettingCommand(
        key: SettingsShiftCatalog::keyFor(ShiftScope::Delivery),
        value: [
            $municipality => [
                ['id' => 'tarde', 'name' => 'Afternoon', 'start' => '14:00', 'end' => '18:00'],
                ['id' => 'mañana', 'name' => 'Morning', 'start' => '08:00', 'end' => '12:00'],
            ],
        ],
    ));

    /** @var list<ShiftView> $views */
    $views = app(QueryBus::class)->ask(new ListServiceShiftsQuery($municipality, 'delivery'));

    expect($views)->toHaveCount(2)
        ->and($views[0])->toBeInstanceOf(ShiftView::class)
        ->and($views[0]->id)->toBe('mañana')
        ->and($views[0]->startsAt)->toBe('08:00')
        ->and($views[1]->id)->toBe('tarde')
        ->and($views[1]->startsAt)->toBe('14:00');
});

it('ignora el municipio sin entrada en el catálogo del ámbito', function (): void {
    $municipality = Uuid::generate()->value;
    $other = Uuid::generate()->value;

    app(CommandBus::class)->dispatch(new SetSettingCommand(
        key: SettingsShiftCatalog::keyFor(ShiftScope::Delivery),
        value: [
            $other => [
                ['id' => 'mañana', 'name' => 'Morning', 'start' => '08:00', 'end' => '12:00'],
            ],
        ],
    ));

    $views = app(QueryBus::class)->ask(new ListServiceShiftsQuery($municipality, 'delivery'));

    expect($views)->toBe([]);
});
