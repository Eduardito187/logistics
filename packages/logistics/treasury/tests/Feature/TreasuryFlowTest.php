<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Outbox\Domain\ValueObject\OutboxMessageId;
use Logistics\Outbox\Domain\ValueObject\OutboxStatus;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Treasury\Application\Command\ReconcileCashSession\ReconcileCashSession;
use Logistics\Treasury\Application\Query\GetCashSession\GetCashSession;
use Logistics\Treasury\Application\Query\ListCashSessions\ListCashSessions;
use Logistics\Treasury\Application\ReadModel\CashSessionView;
use Logistics\Treasury\Infrastructure\Dispatch\CashCollectionDispatcher;
use Logistics\Treasury\Infrastructure\Persistence\Eloquent\Model\CashSessionRecord;

/**
 * Stack completo del contexto Treasury contra logistics_test: el adaptador de outbox abre/acumula la caja,
 * el comando de conciliación corre por el CommandBus (→ repositorio + outbox) y las consultas CQRS. Skip
 * sin PostgreSQL.
 */
beforeEach(function (): void {
    $this->commands = app(CommandBus::class);
    $this->queries = app(QueryBus::class);
    $this->dispatcher = app(CashCollectionDispatcher::class);
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/**
 * @param array<string, mixed> $payload
 */
function treasuryFeatureMessage(array $payload): OutboxMessage
{
    $now = new DateTimeImmutable('2026-12-04T14:00:00+00:00');

    return OutboxMessage::restore(
        OutboxMessageId::generate(),
        Uuid::generate(),
        'execution.delivery',
        Uuid::generate()->value,
        'execution.payment_collected',
        $payload,
        OutboxStatus::Pending,
        0,
        $now,
        $now,
        null,
        null,
    );
}

function treasuryFeaturePayload(string $deliveryId, int $amountCents, string $actorId = '9001'): array
{
    return [
        'delivery_id' => $deliveryId,
        'shipment_id' => Uuid::generate()->value,
        'order_reference' => '100045',
        'method' => 'cash',
        'amount_cents' => $amountCents,
        'currency' => 'BOB',
        'collected_by_user_id' => $actorId,
        'collected_by_device_id' => 'dev-1',
        'fulfillment_mode' => 'owned',
        'carrier_id' => null,
        'occurred_at' => '2026-12-04T10:00:00+00:00',
    ];
}

it('abre y acumula la caja del día desde el COD y la persiste', function (): void {
    $actor = 'actor-'.Uuid::generate()->value;
    $this->dispatcher->dispatch(treasuryFeatureMessage(treasuryFeaturePayload('del-'.Uuid::generate()->value, 120000, $actor)));
    $this->dispatcher->dispatch(treasuryFeatureMessage(treasuryFeaturePayload('del-'.Uuid::generate()->value, 65000, $actor)));

    $this->assertDatabaseHas('treasury_cash_sessions', [
        'actor_id' => $actor,
        'session_date' => '2026-12-04',
        'collected_cents' => 185000,
        'status' => 'open',
    ]);
});

it('concilia una caja por el CommandBus y encola el evento en el outbox', function (): void {
    $actor = 'actor-'.Uuid::generate()->value;
    $this->dispatcher->dispatch(treasuryFeatureMessage(treasuryFeaturePayload('del-'.Uuid::generate()->value, 200000, $actor)));

    /** @var CashSessionRecord $record */
    $record = CashSessionRecord::query()->where('actor_id', $actor)->firstOrFail();
    $id = (string) $record->getKey();

    $this->commands->dispatch(new ReconcileCashSession(
        declaredCents: 199500,
        reconciledBy: 'office',
        cashSessionId: $id,
    ));

    /** @var CashSessionView|null $view */
    $view = $this->queries->ask(new GetCashSession(cashSessionId: $id));
    expect($view)->not->toBeNull()
        ->and($view->toArray()['status'])->toBe('reconciled')
        ->and($view->toArray()['declared_cents'])->toBe(199500)
        ->and($view->toArray()['variance_cents'])->toBe(-500);

    expect(DB::table('outbox_messages')->where('event_name', 'treasury.cash_session_reconciled')->count())
        ->toBeGreaterThanOrEqual(1);
});

it('lista cajas filtrando por actor y estado', function (): void {
    $actor = 'actor-'.Uuid::generate()->value;
    $this->dispatcher->dispatch(treasuryFeatureMessage(treasuryFeaturePayload('del-'.Uuid::generate()->value, 50000, $actor)));

    /** @var list<CashSessionView> $open */
    $open = $this->queries->ask(new ListCashSessions(actorId: $actor, status: 'open'));

    $actors = array_map(static fn (CashSessionView $v): string => $v->actorId, $open);
    expect($actors)->toContain($actor);
});
