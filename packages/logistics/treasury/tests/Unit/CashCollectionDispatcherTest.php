<?php

declare(strict_types=1);

use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Outbox\Domain\ValueObject\OutboxMessageId;
use Logistics\Outbox\Domain\ValueObject\OutboxStatus;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Treasury\Domain\Contract\CashSessionRepository;
use Logistics\Treasury\Domain\Model\CashSession;
use Logistics\Treasury\Domain\ValueObject\CashSessionId;
use Logistics\Treasury\Domain\ValueObject\CashSessionStatus;
use Logistics\Treasury\Infrastructure\Dispatch\CashCollectionDispatcher;

/**
 * Adaptador execution.payment_collected → CashSession.recordCollection. PHP puro con un repositorio en
 * memoria; verifica el ruteo por nombre, la apertura/acumulación por actor+día, la idempotencia por
 * entrega y la tolerancia a eventos ajenos o payloads incompletos.
 *
 * @return CashSessionRepository&object{saved: list<CashSession>}
 */
function treasuryInMemoryRepo(): CashSessionRepository
{
    return new class implements CashSessionRepository
    {
        /** @var array<string, CashSession> */
        public array $byId = [];

        /** @var list<CashSession> */
        public array $saved = [];

        public function nextIdentity(): CashSessionId
        {
            return CashSessionId::generate();
        }

        public function save(CashSession $session): void
        {
            $this->byId[$session->id()->toString()] = $session;
            $this->saved[] = $session;
        }

        public function findById(CashSessionId $id): ?CashSession
        {
            return $this->byId[$id->toString()] ?? null;
        }

        public function findOpenByActorAndDate(string $actorId, string $sessionDate): ?CashSession
        {
            foreach ($this->byId as $session) {
                if ($session->actorId() === $actorId
                    && $session->sessionDate() === $sessionDate
                    && $session->status() === CashSessionStatus::Open) {
                    return $session;
                }
            }

            return null;
        }

        public function filter(?string $actorId, ?string $sessionDate, ?string $status, ?int $limit = null, ?int $offset = null): array
        {
            return array_values($this->byId);
        }

        public function countFilter(?string $actorId, ?string $sessionDate, ?string $status): int
        {
            return count($this->byId);
        }
    };
}

/**
 * Mensaje de outbox Pending con el payload dado.
 *
 * @param array<string, mixed> $payload
 */
function treasuryMessage(array $payload, string $eventName = 'execution.payment_collected'): OutboxMessage
{
    $now = new DateTimeImmutable('2026-12-04T14:00:00+00:00');

    return OutboxMessage::restore(
        OutboxMessageId::generate(),
        Uuid::generate(),
        'execution.delivery',
        Uuid::generate()->value,
        $eventName,
        $payload,
        OutboxStatus::Pending,
        0,
        $now,
        $now,
        null,
        null,
    );
}

/**
 * Payload PIN del COD (contrato acordado con el coordinador).
 *
 * @return array<string, mixed>
 */
function treasuryPayload(): array
{
    return [
        'delivery_id' => 'del-1',
        'shipment_id' => 'shp-1',
        'order_reference' => '100045',
        'method' => 'cash',
        'amount_cents' => 120000,
        'currency' => 'BOB',
        'collected_by_user_id' => '9001',
        'collected_by_device_id' => 'dev-1',
        'fulfillment_mode' => 'owned',
        'carrier_id' => null,
        'occurred_at' => '2026-12-04T10:00:00+00:00',
    ];
}

it('abre la caja del actor+día y registra el cobro', function (): void {
    $repo = treasuryInMemoryRepo();
    (new CashCollectionDispatcher($repo))->dispatch(treasuryMessage(treasuryPayload()));

    $session = $repo->findOpenByActorAndDate('9001', '2026-12-04');
    expect($session)->not->toBeNull()
        ->and($session->collectedTotal()->cents)->toBe(120000)
        ->and($session->entries())->toHaveCount(1)
        ->and($session->entries()[0]['delivery_id'])->toBe('del-1');
});

it('acumula un segundo cobro del mismo actor+día en la misma caja', function (): void {
    $repo = treasuryInMemoryRepo();
    $dispatcher = new CashCollectionDispatcher($repo);

    $dispatcher->dispatch(treasuryMessage(treasuryPayload()));
    $second = treasuryPayload();
    $second['delivery_id'] = 'del-2';
    $second['method'] = 'qr';
    $second['amount_cents'] = 65000;
    $dispatcher->dispatch(treasuryMessage($second));

    $session = $repo->findOpenByActorAndDate('9001', '2026-12-04');
    expect($session->collectedTotal()->cents)->toBe(185000)
        ->and($session->entries())->toHaveCount(2);
});

it('es idempotente por delivery_id ante una reentrega del outbox', function (): void {
    $repo = treasuryInMemoryRepo();
    $dispatcher = new CashCollectionDispatcher($repo);

    $dispatcher->dispatch(treasuryMessage(treasuryPayload()));
    $dispatcher->dispatch(treasuryMessage(treasuryPayload()));

    $session = $repo->findOpenByActorAndDate('9001', '2026-12-04');
    expect($session->collectedTotal()->cents)->toBe(120000)
        ->and($session->entries())->toHaveCount(1);
    // La reentrega no vuelve a persistir (recordCollection devolvió false).
    expect($repo->saved)->toHaveCount(1);
});

it('no hace nada ante un evento ajeno', function (): void {
    $repo = treasuryInMemoryRepo();
    (new CashCollectionDispatcher($repo))->dispatch(treasuryMessage(treasuryPayload(), 'otro.evento'));

    expect($repo->saved)->toBe([]);
});

it('es tolerante: ignora un payload sin los campos requeridos', function (): void {
    $repo = treasuryInMemoryRepo();
    (new CashCollectionDispatcher($repo))->dispatch(treasuryMessage([
        'delivery_id' => 'del-1',
        // falta collected_by_user_id, amount_cents, currency, method
    ]));

    expect($repo->saved)->toBe([]);
});

it('es tolerante: ignora un método de pago desconocido', function (): void {
    $repo = treasuryInMemoryRepo();
    $payload = treasuryPayload();
    $payload['method'] = 'bitcoin';
    (new CashCollectionDispatcher($repo))->dispatch(treasuryMessage($payload));

    expect($repo->saved)->toBe([]);
});

it('deriva la jornada de occurred_at', function (): void {
    $repo = treasuryInMemoryRepo();
    $payload = treasuryPayload();
    $payload['occurred_at'] = '2026-11-30T23:30:00+00:00';
    (new CashCollectionDispatcher($repo))->dispatch(treasuryMessage($payload));

    expect($repo->findOpenByActorAndDate('9001', '2026-11-30'))->not->toBeNull();
});
