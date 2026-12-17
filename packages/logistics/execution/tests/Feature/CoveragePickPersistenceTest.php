<?php

declare(strict_types=1);

use Logistics\Execution\Infrastructure\Persistence\Eloquent\PickLineRecord;
use Logistics\Execution\Infrastructure\Persistence\Eloquent\PickTaskRecord;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Cobertura de los registros Eloquent de la lista de picking (tarea + renglones) y su relación. Persistir y
 * releer ejercita casts, tabla y la relación lines(). No caza bugs: carga el modelo real contra logistics_test.
 */
beforeEach(function (): void {
    // nada
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('persiste y relee una tarea de picking con sus renglones', function (): void {
    $task = PickTaskRecord::query()->create([
        'id' => Uuid::generate()->value,
        'shipment_id' => Uuid::generate()->value,
        'node_id' => Uuid::generate()->value,
        'status' => 'OPEN',
        'opened_at' => '2026-10-13T08:00:00+00:00',
    ]);

    PickLineRecord::query()->create([
        'id' => Uuid::generate()->value,
        'pick_task_id' => $task->id,
        'unit_id' => 'U-1',
        'sku' => 'SKU-1',
        'product_name' => 'Heladera',
        'location_id' => 'LOC-1',
        'location_code' => 'A-01-03-B',
        'quantity' => 2,
        'picked_at' => null,
    ]);
    PickLineRecord::query()->create([
        'id' => Uuid::generate()->value,
        'pick_task_id' => $task->id,
        'unit_id' => 'U-2',
        'quantity' => 1,
        'picked_at' => '2026-10-13T08:30:00+00:00',
    ]);

    $reloaded = PickTaskRecord::query()->with('lines')->findOrFail($task->id);

    expect($reloaded->status)->toBe('OPEN')
        ->and($reloaded->lines)->toHaveCount(2)
        ->and($reloaded->lines->firstWhere('unit_id', 'U-1')->quantity)->toBe(2)
        ->and($reloaded->lines->firstWhere('unit_id', 'U-1')->sku)->toBe('SKU-1');
});
