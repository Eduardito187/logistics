<?php

declare(strict_types=1);

use Logistics\Capacity\Domain\Exception\CapacityException;
use Logistics\Capacity\Domain\ValueObject\ServiceShift;
use Logistics\Capacity\Domain\ValueObject\TimeSlot;

it('builds a shift and exposes its window in HH:MM', function (): void {
    $shift = ServiceShift::create('shift-1', 'Morning', TimeSlot::fromString('09:00-13:00'));

    expect($shift->id)->toBe('shift-1')
        ->and($shift->name)->toBe('Morning')
        ->and($shift->start())->toBe('09:00')
        ->and($shift->end())->toBe('13:00')
        ->and($shift->toArray())->toBe([
            'id' => 'shift-1',
            'name' => 'Morning',
            'start' => '09:00',
            'end' => '13:00',
        ]);
});

it('trims the identifier and the name', function (): void {
    $shift = ServiceShift::create('  shift-1  ', '  Morning  ', TimeSlot::fromString('09:00-13:00'));

    expect($shift->id)->toBe('shift-1')
        ->and($shift->name)->toBe('Morning');
});

it('hydrates from separate start and end', function (): void {
    $shift = ServiceShift::fromArray([
        'id' => 'shift-1',
        'name' => 'Afternoon',
        'start' => '14:00',
        'end' => '18:00',
    ]);

    expect($shift->start())->toBe('14:00')
        ->and($shift->end())->toBe('18:00');
});

it('hydrates from a joined window', function (): void {
    $shift = ServiceShift::fromArray([
        'id' => 'shift-1',
        'name' => 'Afternoon',
        'window' => '14:00-18:00',
    ]);

    expect($shift->toArray()['start'])->toBe('14:00')
        ->and($shift->toArray()['end'])->toBe('18:00');
});

it('rejects an empty identifier', function (): void {
    expect(fn () => ServiceShift::create('', 'Morning', TimeSlot::fromString('09:00-13:00')))
        ->toThrow(CapacityException::class, 'identificador');
});

it('rejects an empty name', function (): void {
    expect(fn () => ServiceShift::create('shift-1', '   ', TimeSlot::fromString('09:00-13:00')))
        ->toThrow(CapacityException::class, 'nombre');
});

it('rejects a window whose start is not before its end', function (): void {
    expect(fn () => ServiceShift::fromArray(['id' => 'shift-1', 'name' => 'Bad', 'start' => '13:00', 'end' => '09:00']))
        ->toThrow(CapacityException::class, 'antes de terminar');
});

it('rejects a malformed window', function (): void {
    expect(fn () => ServiceShift::fromArray(['id' => 'shift-1', 'name' => 'Bad', 'start' => '9', 'end' => '18']))
        ->toThrow(CapacityException::class, 'formato inválido');
});

it('compares two shifts by value', function (): void {
    $a = ServiceShift::create('shift-1', 'Morning', TimeSlot::fromString('09:00-13:00'));
    $b = ServiceShift::create('shift-1', 'Morning', TimeSlot::fromString('09:00-13:00'));
    $c = ServiceShift::create('shift-2', 'Morning', TimeSlot::fromString('09:00-13:00'));

    expect($a->equals($b))->toBeTrue()
        ->and($a->equals($c))->toBeFalse();
});
