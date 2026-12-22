<?php

declare(strict_types=1);

use Logistics\Outbox\Application\EventLog\EntityTimelineView;
use Logistics\Outbox\Application\Query\GetEntityTimeline\GetEntityTimelineQuery;
use Logistics\Outbox\Domain\ValueObject\OutboxStatus;
use Logistics\Outbox\Infrastructure\Persistence\Eloquent\OutboxMessageRecord;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Event log de negocio (D4): GetEntityTimeline devuelve la línea de tiempo inmutable de UNA entidad leída del
 * outbox, en orden cronológico ASCENDENTE y paginada por SQL, con etiqueta legible del evento y resumen del
 * payload. Corre contra PostgreSQL (logistics_test), igual que el resto del outbox.
 */
const TIMELINE_PG_REASON = 'Requiere PostgreSQL (logistics_test).';

beforeEach(function (): void {
    if (env('DB_CONNECTION') !== 'pgsql') {
        $this->markTestSkipped(TIMELINE_PG_REASON);
    }
});

function timelineQueryBus(): QueryBus
{
    /** @var QueryBus $bus */
    $bus = app(QueryBus::class);

    return $bus;
}

/**
 * Siembra N hechos de la misma entidad con created_at creciente (hecho i en now()-((N-i) minutos)).
 */
function seedEntityEvents(string $aggregateType, string $aggregateId, int $count): void
{
    for ($i = 0; $i < $count; $i++) {
        OutboxMessageRecord::factory()->create([
            'id' => Uuid::generate()->value,
            'event_id' => Uuid::generate()->value,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'event_name' => 'shipments.shipment_event_'.$i,
            'payload' => ['order' => 'DM-100245', 'step' => $i],
            'status' => OutboxStatus::Dispatched->value,
            'created_at' => now('+00:00')->subMinutes($count - $i),
            'available_at' => now('+00:00')->subMinutes($count - $i),
            'dispatched_at' => now('+00:00')->subMinutes($count - $i),
        ]);
    }
}

it('devuelve el timeline de una entidad en orden cronológico ascendente', function (): void {
    $id = Uuid::generate()->value;
    seedEntityEvents('shipments.shipment', $id, 4);
    // Ruido: otra entidad del mismo tipo que NO debe aparecer.
    seedEntityEvents('shipments.shipment', Uuid::generate()->value, 3);

    /** @var EntityTimelineView $view */
    $view = timelineQueryBus()->ask(new GetEntityTimelineQuery('shipments.shipment', $id, 1, 50));

    expect($view)->toBeInstanceOf(EntityTimelineView::class)
        ->and($view->total)->toBe(4)
        ->and($view->entries)->toHaveCount(4)
        // Ascendente: el primero sembrado (step 0) va primero.
        ->and($view->entries[0]->eventName)->toBe('shipments.shipment_event_0')
        ->and($view->entries[3]->eventName)->toBe('shipments.shipment_event_3')
        ->and($view->entries[0]->createdAt <= $view->entries[3]->createdAt)->toBeTrue();
});

it('etiqueta el evento de forma legible y resume el payload', function (): void {
    $id = Uuid::generate()->value;
    OutboxMessageRecord::factory()->create([
        'id' => Uuid::generate()->value,
        'event_id' => Uuid::generate()->value,
        'aggregate_type' => 'shipments.shipment',
        'aggregate_id' => $id,
        'event_name' => 'shipments.shipment_delivered',
        'payload' => ['order' => 'DM-100245', 'packages' => 3, 'signed' => true],
        'status' => OutboxStatus::Dispatched->value,
    ]);

    /** @var EntityTimelineView $view */
    $view = timelineQueryBus()->ask(new GetEntityTimelineQuery('shipments.shipment', $id, 1, 50));

    $entry = $view->entries[0];
    expect($entry->eventLabel)->toBe('Shipment delivered')
        ->and($entry->payloadSummary)->toContain('order: DM-100245')
        ->and($entry->payloadSummary)->toContain('packages: 3')
        ->and($entry->payloadSummary)->toContain('signed: true')
        ->and($entry->toArray())->toHaveKeys(['event_id', 'event_name', 'event_label', 'payload_summary', 'status', 'created_at', 'dispatched_at']);
});

it('pagina el timeline por SQL respetando total y last_page', function (): void {
    $id = Uuid::generate()->value;
    seedEntityEvents('execution.delivery', $id, 5);

    /** @var EntityTimelineView $first */
    $first = timelineQueryBus()->ask(new GetEntityTimelineQuery('execution.delivery', $id, 1, 2));
    /** @var EntityTimelineView $second */
    $second = timelineQueryBus()->ask(new GetEntityTimelineQuery('execution.delivery', $id, 2, 2));

    expect($first->total)->toBe(5)
        ->and($first->entries)->toHaveCount(2)
        ->and($first->lastPage())->toBe(3)
        ->and($second->entries)->toHaveCount(2)
        // Sin solapamiento entre páginas (ids distintos).
        ->and($first->entries[0]->eventId)->not->toBe($second->entries[0]->eventId)
        ->and($first->toArray())->toHaveKeys(['aggregate_type', 'aggregate_id', 'data', 'meta']);
});

it('devuelve timeline vacío cuando falta tipo o id (sin tocar la base)', function (): void {
    /** @var EntityTimelineView $view */
    $view = timelineQueryBus()->ask(new GetEntityTimelineQuery('', '', 1, 50));

    expect($view->total)->toBe(0)
        ->and($view->entries)->toBe([]);
});
