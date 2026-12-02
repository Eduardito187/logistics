<?php

declare(strict_types=1);

use Logistics\Shipments\Application\Reschedule\ReschedulePresetResolver;
use Logistics\Shipments\Application\Reschedule\ResolvedSchedule;

/*
| Derivación server-side de la reprogramación por PRESET. Unitario y determinista: el "ahora" entra como
| parámetro con offset EXPLÍCITO (+00:00), nunca una fecha naïve.
*/

/** Dos turnos de entrega del municipio (mañana y tarde), a propósito desordenados en la entrada. */
function presetShifts(): array
{
    return [
        ['id' => 'afternoon', 'starts_at' => '14:00', 'ends_at' => '18:00'],
        ['id' => 'morning', 'starts_at' => '08:00', 'ends_at' => '12:00'],
    ];
}

function presetNow(string $moment): DateTimeImmutable
{
    return new DateTimeImmutable($moment);
}

it('siguiente día: toma el día siguiente con el primer turno del municipio', function (): void {
    $resolved = (new ReschedulePresetResolver)->resolve(
        ReschedulePresetResolver::NEXT_DAY,
        presetNow('2026-12-01T10:00:00+00:00'),
        null,
        presetShifts(),
        null,
        null,
        null,
        null,
    );

    expect($resolved)->toBeInstanceOf(ResolvedSchedule::class)
        ->and($resolved->date)->toBe('2026-12-02')
        ->and($resolved->windowStart)->toBe('08:00')
        ->and($resolved->windowEnd)->toBe('12:00');
});

it('siguiente día: el día siguiente a la fecha ACTUAL del envío cuando es posterior a hoy', function (): void {
    $resolved = (new ReschedulePresetResolver)->resolve(
        ReschedulePresetResolver::NEXT_DAY,
        presetNow('2026-12-01T10:00:00+00:00'),
        '2026-12-10',
        presetShifts(),
        null,
        null,
        null,
        null,
    );

    expect($resolved->date)->toBe('2026-12-11');
});

it('siguiente día: sin turnos configurados usa la ventana solicitada (fallback)', function (): void {
    $resolved = (new ReschedulePresetResolver)->resolve(
        ReschedulePresetResolver::NEXT_DAY,
        presetNow('2026-12-01T10:00:00+00:00'),
        null,
        [],
        null,
        null,
        '09:00',
        '11:00',
    );

    expect($resolved)->not->toBeNull()
        ->and($resolved->date)->toBe('2026-12-02')
        ->and($resolved->windowStart)->toBe('09:00')
        ->and($resolved->windowEnd)->toBe('11:00');
});

it('siguiente día: sin turnos ni ventana no se puede resolver', function (): void {
    $resolved = (new ReschedulePresetResolver)->resolve(
        ReschedulePresetResolver::NEXT_DAY,
        presetNow('2026-12-01T10:00:00+00:00'),
        null,
        [],
        null,
        null,
        null,
        null,
    );

    expect($resolved)->toBeNull();
});

it('siguiente turno: el próximo turno de HOY que aún no empezó', function (): void {
    // 10:00: el turno de mañana (08:00) ya pasó; el próximo es la tarde (14:00) de hoy.
    $resolved = (new ReschedulePresetResolver)->resolve(
        ReschedulePresetResolver::NEXT_SHIFT,
        presetNow('2026-12-01T10:00:00+00:00'),
        null,
        presetShifts(),
        null,
        null,
        null,
        null,
    );

    expect($resolved->date)->toBe('2026-12-01')
        ->and($resolved->windowStart)->toBe('14:00')
        ->and($resolved->windowEnd)->toBe('18:00');
});

it('siguiente turno: si ya pasaron todos los de hoy, el primero de mañana', function (): void {
    $resolved = (new ReschedulePresetResolver)->resolve(
        ReschedulePresetResolver::NEXT_SHIFT,
        presetNow('2026-12-01T19:00:00+00:00'),
        null,
        presetShifts(),
        null,
        null,
        null,
        null,
    );

    expect($resolved->date)->toBe('2026-12-02')
        ->and($resolved->windowStart)->toBe('08:00')
        ->and($resolved->windowEnd)->toBe('12:00');
});

it('siguiente turno: sin turnos configurados no se puede resolver', function (): void {
    $resolved = (new ReschedulePresetResolver)->resolve(
        ReschedulePresetResolver::NEXT_SHIFT,
        presetNow('2026-12-01T10:00:00+00:00'),
        null,
        [],
        null,
        null,
        null,
        null,
    );

    expect($resolved)->toBeNull();
});

it('hora puntual: respeta la fecha y la ventana solicitadas', function (): void {
    $resolved = (new ReschedulePresetResolver)->resolve(
        ReschedulePresetResolver::SPECIFIC_TIME,
        presetNow('2026-12-01T10:00:00+00:00'),
        null,
        presetShifts(),
        null,
        '2026-12-05',
        '15:30',
        '17:30',
    );

    expect($resolved->date)->toBe('2026-12-05')
        ->and($resolved->windowStart)->toBe('15:30')
        ->and($resolved->windowEnd)->toBe('17:30');
});

it('hora puntual: con shift_id toma la ventana de ese turno', function (): void {
    $resolved = (new ReschedulePresetResolver)->resolve(
        ReschedulePresetResolver::SPECIFIC_TIME,
        presetNow('2026-12-01T10:00:00+00:00'),
        null,
        presetShifts(),
        'afternoon',
        '2026-12-05',
        null,
        null,
    );

    expect($resolved->windowStart)->toBe('14:00')
        ->and($resolved->windowEnd)->toBe('18:00');
});

it('hora puntual: sin fecha no se puede resolver', function (): void {
    $resolved = (new ReschedulePresetResolver)->resolve(
        ReschedulePresetResolver::SPECIFIC_TIME,
        presetNow('2026-12-01T10:00:00+00:00'),
        null,
        presetShifts(),
        null,
        null,
        '15:30',
        '17:30',
    );

    expect($resolved)->toBeNull();
});

it('un preset desconocido no resuelve nada', function (): void {
    $resolved = (new ReschedulePresetResolver)->resolve(
        'whatever',
        presetNow('2026-12-01T10:00:00+00:00'),
        null,
        presetShifts(),
        null,
        '2026-12-05',
        '15:30',
        '17:30',
    );

    expect($resolved)->toBeNull();
});
