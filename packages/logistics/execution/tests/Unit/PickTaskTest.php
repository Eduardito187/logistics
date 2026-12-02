<?php

declare(strict_types=1);

use Logistics\Execution\Domain\Event\PickTaskAssembled;
use Logistics\Execution\Domain\Event\PickTaskClosed;
use Logistics\Execution\Domain\Event\UnitPicked;
use Logistics\Execution\Domain\Exception\ExecutionException;
use Logistics\Execution\Domain\Model\PickTask;
use Logistics\Execution\Domain\ValueObject\PickLine;
use Logistics\Execution\Domain\ValueObject\PickStatus;
use Logistics\Execution\Domain\ValueObject\PickTaskId;

const PICK_AT = '2026-12-01T08:00:00+00:00';

/**
 * Lista de tres bultos: dos del SKU-A (ubicación A-01) y uno del SKU-B (ubicación B-02). Reusa el estado por
 * bulto (0.1): cada renglón se recoge por separado.
 */
function pickTask(): PickTask
{
    $lines = [
        PickLine::of('U-1', 'SKU-A', 'Taladro', 'LOC-A', 'A-01'),
        PickLine::of('U-2', 'SKU-A', 'Taladro', 'LOC-A', 'A-01'),
        PickLine::of('U-3', 'SKU-B', 'Martillo', 'LOC-B', 'B-02'),
    ];

    $task = PickTask::assemble(
        PickTaskId::generate(),
        'SHIP-PICK',
        'NODE-CD',
        $lines,
        new DateTimeImmutable(PICK_AT),
    );
    $task->releaseEvents();

    return $task;
}

it('assembles the worklist open with one line per unit', function (): void {
    $task = PickTask::assemble(
        PickTaskId::generate(),
        'SHIP-PICK',
        'NODE-CD',
        [PickLine::of('U-1', 'SKU-A', 'Taladro', 'LOC-A', 'A-01')],
        new DateTimeImmutable(PICK_AT),
    );

    expect($task->status())->toBe(PickStatus::Open)
        ->and($task->pendingUnitIds())->toBe(['U-1'])
        ->and($task->pickedUnitIds())->toBe([]);

    $events = $task->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(PickTaskAssembled::class)
        ->and($events[0]->eventName())->toBe('execution.pick_task_assembled');
});

it('confirms a pick by unit and moves to PICKING, emitting UnitPicked', function (): void {
    $task = pickTask();

    $changed = $task->confirmPick('U-1', new DateTimeImmutable(PICK_AT));

    expect($changed)->toBeTrue()
        ->and($task->status())->toBe(PickStatus::Picking)
        ->and($task->pickedUnitIds())->toBe(['U-1'])
        ->and($task->pendingUnitIds())->toBe(['U-2', 'U-3']);

    $events = $task->releaseEvents();
    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(UnitPicked::class);

    /** @var UnitPicked $picked */
    $picked = $events[0];
    expect($picked->unitId)->toBe('U-1')
        ->and($picked->sku)->toBe('SKU-A')
        ->and($picked->locationId)->toBe('LOC-A');
});

it('closes the list when the last unit is picked', function (): void {
    $task = pickTask();

    $task->confirmPick('U-1', new DateTimeImmutable(PICK_AT));
    $task->confirmPick('U-2', new DateTimeImmutable(PICK_AT));
    $task->releaseEvents();

    $task->confirmPick('U-3', new DateTimeImmutable(PICK_AT));

    expect($task->status())->toBe(PickStatus::Closed)
        ->and($task->isClosed())->toBeTrue()
        ->and($task->pendingUnitIds())->toBe([]);

    $events = $task->releaseEvents();
    // El último pick emite UnitPicked + PickTaskClosed.
    expect($events)->toHaveCount(2)
        ->and($events[0])->toBeInstanceOf(UnitPicked::class)
        ->and($events[1])->toBeInstanceOf(PickTaskClosed::class);
});

it('leaves a balance when only some units are picked (100->80+20 a escala)', function (): void {
    $task = pickTask();

    $task->confirmPick('U-1', new DateTimeImmutable(PICK_AT));

    expect($task->status())->toBe(PickStatus::Picking)
        ->and($task->pickedUnitIds())->toBe(['U-1'])
        ->and($task->pendingUnitIds())->toBe(['U-2', 'U-3']);
});

it('is idempotent: re-confirming a picked unit is a no-op', function (): void {
    $task = pickTask();

    $task->confirmPick('U-1', new DateTimeImmutable(PICK_AT));
    $task->releaseEvents();

    $changed = $task->confirmPick('U-1', new DateTimeImmutable(PICK_AT));

    expect($changed)->toBeFalse()
        ->and($task->pickedUnitIds())->toBe(['U-1'])
        ->and($task->releaseEvents())->toBe([]);
});

it('rejects confirming a unit that is not in the list', function (): void {
    $task = pickTask();

    $task->confirmPick('U-UNKNOWN', new DateTimeImmutable(PICK_AT));
})->throws(ExecutionException::class);

it('finds the first pending unit for a SKU (barcode path)', function (): void {
    $task = pickTask();

    expect($task->firstPendingUnitForSku('SKU-A'))->toBe('U-1');

    $task->confirmPick('U-1', new DateTimeImmutable(PICK_AT));

    expect($task->firstPendingUnitForSku('SKU-A'))->toBe('U-2')
        ->and($task->firstPendingUnitForSku('SKU-A'))->not->toBeNull();

    $task->confirmPick('U-2', new DateTimeImmutable(PICK_AT));

    expect($task->firstPendingUnitForSku('SKU-A'))->toBeNull();
});
