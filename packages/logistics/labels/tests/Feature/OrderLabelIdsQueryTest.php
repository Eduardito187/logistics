<?php

declare(strict_types=1);

use Logistics\Labels\Application\Query\GetOrderLabelIds\GetOrderLabelIds;
use Logistics\Labels\Infrastructure\Persistence\Eloquent\EmittedLabelRecord;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Lado de lectura de las etiquetas emitidas de un pedido (sus `label_id`) que consume la auditoría del ciclo
 * de vida al reasignar camión (ejecución), por el QueryBus, sin leer `labels_emitted` directo.
 */
beforeEach(function (): void {
    // El guardia de abajo salta la suite si no hay PostgreSQL real.
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

it('devuelve los label_id de las etiquetas emitidas de un pedido', function (): void {
    $order = 'ORDER-LABELS-01';
    EmittedLabelRecord::factory()->create(['order_id' => $order, 'label_id' => 'LBL-A']);
    EmittedLabelRecord::factory()->create(['order_id' => $order, 'label_id' => 'LBL-B']);
    // Etiqueta de otro pedido: no debe aparecer.
    EmittedLabelRecord::factory()->create(['order_id' => 'OTRO-PEDIDO', 'label_id' => 'LBL-X']);

    /** @var list<string> $ids */
    $ids = app(QueryBus::class)->ask(new GetOrderLabelIds($order));
    sort($ids);

    expect($ids)->toBe(['LBL-A', 'LBL-B']);
});

it('devuelve lista vacía si el pedido no tiene etiquetas', function (): void {
    expect(app(QueryBus::class)->ask(new GetOrderLabelIds('SIN-ETIQUETAS')))->toBe([]);
});
