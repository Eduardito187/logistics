<?php

declare(strict_types=1);

use Logistics\Capacity\Domain\ValueObject\ShiftScope;
use Logistics\Capacity\Infrastructure\Settings\SettingsShiftCatalog;
use Logistics\Settings\Application\Query\GetSetting\GetSettingQuery;
use Logistics\Shared\Application\Query\Query;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Bus de consulta falso: devuelve el catálogo sembrado solo para la clave del ámbito pedido, emulando el
 * lado de lectura de settings sin tocar la base.
 */
function fakeShiftBus(array $byKey): QueryBus
{
    return new class($byKey) implements QueryBus
    {
        /** @param array<string, mixed> $byKey */
        public function __construct(private array $byKey) {}

        public function ask(Query $query): mixed
        {
            assert($query instanceof GetSettingQuery);

            return $this->byKey[$query->key] ?? null;
        }
    };
}

it('lists the shifts of a municipality ordered by start time', function (): void {
    $catalog = new SettingsShiftCatalog(fakeShiftBus([
        SettingsShiftCatalog::keyFor(ShiftScope::Delivery) => [
            'muni-1' => [
                ['id' => 'pm', 'name' => 'Afternoon', 'start' => '14:00', 'end' => '18:00'],
                ['id' => 'am', 'name' => 'Morning', 'start' => '09:00', 'end' => '13:00'],
            ],
        ],
    ]));

    $shifts = $catalog->shiftsFor('muni-1', 'delivery');

    expect($shifts)->toHaveCount(2)
        ->and($shifts[0]->id)->toBe('am')
        ->and($shifts[0]->name)->toBe('Morning')
        ->and($shifts[0]->startsAt)->toBe('09:00')
        ->and($shifts[0]->endsAt)->toBe('13:00')
        ->and($shifts[1]->id)->toBe('pm');
});

it('finds a shift by id and returns null for an unknown id', function (): void {
    $catalog = new SettingsShiftCatalog(fakeShiftBus([
        SettingsShiftCatalog::keyFor(ShiftScope::Delivery) => [
            'muni-1' => [
                ['id' => 'am', 'name' => 'Morning', 'start' => '09:00', 'end' => '13:00'],
            ],
        ],
    ]));

    expect($catalog->findShift('muni-1', 'delivery', 'am')?->name)->toBe('Morning')
        ->and($catalog->findShift('muni-1', 'delivery', 'nope'))->toBeNull();
});

it('returns empty for an unknown municipality or an unconfigured scope', function (): void {
    $catalog = new SettingsShiftCatalog(fakeShiftBus([
        SettingsShiftCatalog::keyFor(ShiftScope::Delivery) => [
            'muni-1' => [
                ['id' => 'am', 'name' => 'Morning', 'start' => '09:00', 'end' => '13:00'],
            ],
        ],
    ]));

    expect($catalog->shiftsFor('muni-2', 'delivery'))->toBe([])
        ->and($catalog->shiftsFor('muni-1', 'carrier'))->toBe([]);
});

it('skips malformed rows without breaking the read', function (): void {
    $catalog = new SettingsShiftCatalog(fakeShiftBus([
        SettingsShiftCatalog::keyFor(ShiftScope::Delivery) => [
            'muni-1' => [
                ['id' => 'am', 'name' => 'Morning', 'start' => '09:00', 'end' => '13:00'],
                ['id' => 'bad', 'name' => 'Broken', 'start' => '18:00', 'end' => '09:00'],
                'not-an-array',
            ],
        ],
    ]));

    $shifts = $catalog->shiftsFor('muni-1', 'delivery');

    expect($shifts)->toHaveCount(1)
        ->and($shifts[0]->id)->toBe('am');
});
