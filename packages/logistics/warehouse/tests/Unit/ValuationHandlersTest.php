<?php

declare(strict_types=1);

use Logistics\Outbox\Application\RecordDomainEvents;
use Logistics\Outbox\Domain\Contract\OutboxStore;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Shared\Domain\Event\BaseDomainEvent;
use Logistics\Warehouse\Application\Command\CreateWarehouseLiquidation\CreateWarehouseLiquidation;
use Logistics\Warehouse\Application\Command\CreateWarehouseLiquidation\CreateWarehouseLiquidationHandler;
use Logistics\Warehouse\Application\Command\RecordValuedReentry\RecordValuedReentry;
use Logistics\Warehouse\Application\Command\RecordValuedReentry\RecordValuedReentryHandler;
use Logistics\Warehouse\Domain\Contract\ValuationFactorCatalog;
use Logistics\Warehouse\Domain\Contract\ValuedReentryRepository;
use Logistics\Warehouse\Domain\Contract\WarehouseLiquidationRepository;
use Logistics\Warehouse\Domain\Model\ValuedReentry;
use Logistics\Warehouse\Domain\Model\WarehouseLiquidation;
use Logistics\Warehouse\Domain\ValueObject\AssetValuation;
use Logistics\Warehouse\Domain\ValueObject\Money;
use Logistics\Warehouse\Domain\ValueObject\ValuationFactor;
use Logistics\Warehouse\Domain\ValueObject\ValuedReentryId;
use Logistics\Warehouse\Domain\ValueObject\WarehouseLiquidationId;
use Logistics\Warehouse\Infrastructure\Outbox\RecordValuedReentryOnServiceResolved;

function valuationClock(): Clock
{
    return new class implements Clock
    {
        public function now(): DateTimeImmutable
        {
            return new DateTimeImmutable('2026-12-01T12:00:00+00:00');
        }
    };
}

/**
 * @return OutboxStore&object{messages: list<OutboxMessage>}
 */
function valuationOutbox(): OutboxStore
{
    return new class implements OutboxStore
    {
        /** @var list<OutboxMessage> */
        public array $messages = [];

        public function append(OutboxMessage $message): void
        {
            $this->messages[] = $message;
        }

        public function pullBatch(int $limit, DateTimeImmutable $now): array
        {
            return [];
        }

        public function save(OutboxMessage $message): void {}
    };
}

/**
 * Catálogo de factores fijo para pruebas: repaired = 0.5; lo demás = 0.0.
 */
function valuationCatalog(): ValuationFactorCatalog
{
    return new class implements ValuationFactorCatalog
    {
        public function factorFor(string $conditionCode): ValuationFactor
        {
            return ValuationFactor::ofBasisPoints($conditionCode === 'repaired' ? 5000 : 0);
        }

        public function all(): array
        {
            return [['code' => 'repaired', 'label' => 'Repaired', 'factor_bp' => 5000]];
        }
    };
}

/**
 * @param  list<ValuedReentry>                                      $pending
 * @return ValuedReentryRepository&object{saves: int, exists: bool}
 */
function valuationReentryRepo(array $pending = [], bool $exists = false): ValuedReentryRepository
{
    return new class($pending, $exists) implements ValuedReentryRepository
    {
        public int $saves = 0;

        /** @param list<ValuedReentry> $pending */
        public function __construct(public array $pending, public bool $exists) {}

        public function nextIdentity(): ValuedReentryId
        {
            return ValuedReentryId::generate();
        }

        public function save(ValuedReentry $reentry): void
        {
            $this->saves++;
        }

        public function findById(ValuedReentryId $id): ?ValuedReentry
        {
            return null;
        }

        public function existsForSource(string $sourceType, string $sourceReference, string $sku): bool
        {
            return $this->exists;
        }

        public function findPendingByNodeAndPeriod(string $nodeId, string $periodStart, string $periodEnd): array
        {
            return $this->pending;
        }
    };
}

/**
 * Mensaje de outbox que imita `service.service_order_resolved` SIN depender del package service (el reactor
 * consume por nombre y payload): evento anónimo con el tipo y el bloque `restock` dados.
 *
 * @param array<string, mixed>|null $restock
 */
function serviceResolvedMessage(string $aggregateId, string $type, ?array $restock): OutboxMessage
{
    $event = new readonly class($aggregateId, $type, $restock) extends BaseDomainEvent
    {
        /** @param array<string, mixed>|null $restock */
        public function __construct(string $aggregateId, private string $type, private ?array $restock)
        {
            parent::__construct($aggregateId);
        }

        public function eventName(): string
        {
            return 'service.service_order_resolved';
        }

        public function payload(): array
        {
            return ['type' => $this->type, 'restock' => $this->restock];
        }
    };

    return OutboxMessage::fromDomainEvent($event, 'service.service_order', new DateTimeImmutable);
}

it('RecordValuedReentry resuelve el factor del catálogo, guarda y publica el evento', function (): void {
    $repo = valuationReentryRepo();
    $outbox = valuationOutbox();
    $handler = new RecordValuedReentryHandler(
        $repo,
        valuationCatalog(),
        new RecordDomainEvents($outbox, valuationClock()),
        valuationClock(),
    );

    $handler->handle(new RecordValuedReentry(
        nodeId: '0190a0b0-0000-7000-8000-0000000000aa',
        sku: 'SKU-1',
        quantity: 1,
        conditionCode: 'repaired',
        baseValueCents: 20000,
        sourceType: 'service_order',
        sourceReference: 'SO-1',
    ));

    expect($repo->saves)->toBe(1)
        ->and($outbox->messages)->toHaveCount(1)
        ->and($outbox->messages[0]->eventName())->toBe('warehouse.valued_reentry_recorded')
        ->and($outbox->messages[0]->payload()['adjusted_value_cents'])->toBe(10000);
});

it('RecordValuedReentry es idempotente: no duplica si ya existe para el origen y SKU', function (): void {
    $repo = valuationReentryRepo(exists: true);
    $outbox = valuationOutbox();
    $handler = new RecordValuedReentryHandler(
        $repo,
        valuationCatalog(),
        new RecordDomainEvents($outbox, valuationClock()),
        valuationClock(),
    );

    $handler->handle(new RecordValuedReentry(
        nodeId: '0190a0b0-0000-7000-8000-0000000000aa',
        sku: 'SKU-1',
        quantity: 1,
        conditionCode: 'repaired',
        baseValueCents: 20000,
        sourceType: 'service_order',
        sourceReference: 'SO-1',
    ));

    expect($repo->saves)->toBe(0)
        ->and($outbox->messages)->toBe([]);
});

it('CreateWarehouseLiquidation consume los pendientes, suma el valor y publica los eventos', function (): void {
    $node = '0190a0b0-0000-7000-8000-0000000000aa';
    $mkReentry = static function (int $base, int $bp, string $ref) use ($node): ValuedReentry {
        $r = ValuedReentry::record(
            ValuedReentryId::generate(),
            $node,
            'SKU-'.$ref,
            1,
            AssetValuation::of('repaired', ValuationFactor::ofBasisPoints($bp), Money::of($base, 'BOB')),
            'service_order',
            $ref,
            new DateTimeImmutable('2026-12-10T10:00:00+00:00'),
        );
        $r->releaseEvents();

        return $r;
    };

    $pending = [$mkReentry(20000, 5000, 'SO-1'), $mkReentry(10000, 8000, 'SO-2')];
    $reentryRepo = valuationReentryRepo($pending);
    $outbox = valuationOutbox();

    $liqRepo = new class implements WarehouseLiquidationRepository
    {
        public ?WarehouseLiquidation $saved = null;

        public function nextIdentity(): WarehouseLiquidationId
        {
            return WarehouseLiquidationId::generate();
        }

        public function save(WarehouseLiquidation $liquidation): void
        {
            $this->saved = $liquidation;
        }

        public function findById(WarehouseLiquidationId $id): ?WarehouseLiquidation
        {
            return null;
        }

        public function referenceExists(string $nodeId, string $reference): bool
        {
            return false;
        }
    };

    $handler = new CreateWarehouseLiquidationHandler(
        $liqRepo,
        $reentryRepo,
        new RecordDomainEvents($outbox, valuationClock()),
        valuationClock(),
    );

    $handler->handle(new CreateWarehouseLiquidation($node, 'LIQ-2026-12', '2026-12-01', '2026-12-31'));

    // 2 reingresos guardados + 1 liquidación.
    expect($reentryRepo->saves)->toBe(2)
        ->and($liqRepo->saved?->total()->cents)->toBe(18000)
        ->and($liqRepo->saved?->itemCount())->toBe(2);

    // Eventos: 2 valued_reentry_liquidated + 1 liquidation_opened.
    $names = array_map(static fn (OutboxMessage $m): string => $m->eventName(), $outbox->messages);
    expect($names)->toContain('warehouse.liquidation_opened')
        ->and($names)->toContain('warehouse.valued_reentry_liquidated')
        ->and($outbox->messages)->toHaveCount(3);
});

it('el reactor service_order_resolved (repair) despacha RecordValuedReentry con los datos del activo', function (): void {
    $bus = new class implements CommandBus
    {
        /** @var list<Command> */
        public array $captured = [];

        public function dispatch(Command $command): void
        {
            $this->captured[] = $command;
        }
    };

    $reactor = new RecordValuedReentryOnServiceResolved($bus);

    $reactor->dispatch(serviceResolvedMessage('0190a0b0-0000-7000-8000-0000000000f1', 'repair', [
        'sku' => 'SKU-1',
        'quantity' => 1,
        'base_value_cents' => 20000,
        'node_id' => '0190a0b0-0000-7000-8000-0000000000aa',
        'condition' => 'repaired',
        'currency' => 'BOB',
    ]));

    expect($bus->captured)->toHaveCount(1);
    /** @var RecordValuedReentry $command */
    $command = $bus->captured[0];
    expect($command)->toBeInstanceOf(RecordValuedReentry::class)
        ->and($command->sku)->toBe('SKU-1')
        ->and($command->baseValueCents)->toBe(20000)
        ->and($command->conditionCode)->toBe('repaired')
        ->and($command->sourceType)->toBe('service_order')
        ->and($command->sourceReference)->toBe('0190a0b0-0000-7000-8000-0000000000f1');
});

it('el reactor ignora resoluciones que no son reparación o sin activo', function (): void {
    $bus = new class implements CommandBus
    {
        /** @var list<Command> */
        public array $captured = [];

        public function dispatch(Command $command): void
        {
            $this->captured[] = $command;
        }
    };
    $reactor = new RecordValuedReentryOnServiceResolved($bus);

    // Instalación (no repair) con activo: se ignora.
    $reactor->dispatch(serviceResolvedMessage('id-1', 'install', [
        'sku' => 'SKU-1', 'quantity' => 1, 'base_value_cents' => 100, 'node_id' => 'n', 'condition' => null, 'currency' => 'BOB',
    ]));
    // Reparación SIN activo: se ignora.
    $reactor->dispatch(serviceResolvedMessage('id-2', 'repair', null));

    expect($bus->captured)->toBe([]);
});
