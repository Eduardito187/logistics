<?php

declare(strict_types=1);

use Logistics\Customs\Application\Command\RegisterBondedEntry\RegisterBondedEntry;
use Logistics\Customs\Infrastructure\Outbox\OpenBondedEntryOnImportReceived;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Outbox\Domain\ValueObject\OutboxMessageId;
use Logistics\Outbox\Domain\ValueObject\OutboxStatus;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\Clock\Clock;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Reactor procurement → customs (I-081): la recepción de una OC de importación abre la entrada bonded.
 * PHP puro con un bus que captura los comandos y un reloj fijo.
 */
function customsImportBus(): CommandBus
{
    return new class implements CommandBus
    {
        /** @var list<Command> */
        public array $commands = [];

        public function dispatch(Command $command): void
        {
            $this->commands[] = $command;
        }
    };
}

function obeImportFixedClock(string $now = '2026-12-10T12:00:00+00:00'): Clock
{
    return new class($now) implements Clock
    {
        public function __construct(private string $now) {}

        public function now(): DateTimeImmutable
        {
            return new DateTimeImmutable($this->now);
        }
    };
}

/**
 * @param array<string, mixed> $payload
 */
function customsImportMessage(array $payload, string $eventName = 'procurement.import_goods_received'): OutboxMessage
{
    $now = new DateTimeImmutable('2026-12-10T12:00:00+00:00');

    return OutboxMessage::restore(
        OutboxMessageId::generate(),
        Uuid::generate(),
        'procurement.purchase_order',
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

it('abre una entrada bonded (RegisterBondedEntry) desde la recepción de una OC de importación', function (): void {
    $bus = customsImportBus();
    $dispatcher = new OpenBondedEntryOnImportReceived($bus, obeImportFixedClock(), 60);

    $dispatcher->dispatch(customsImportMessage([
        'purchase_order_id' => '01999000-0000-7000-8000-0000000c0900',
        'number' => 'PO-IMP-001',
        'supplier_id' => '01935000-0000-7000-8000-00000000aaaa',
        'warehouse_id' => 'wh-bonded',
        'currency' => 'USD',
        'incoterm' => 'FOB',
        'goods_receipt_ref' => 'PO-IMP-001',
        'lines' => [
            ['sku' => 'DIS-TV-55', 'accepted' => 10, 'unit_cost_cents' => 123450, 'expires_at' => null],
        ],
    ]));

    expect($bus->commands)->toHaveCount(1);
    $command = $bus->commands[0];
    assert($command instanceof RegisterBondedEntry);

    expect($command->bondedNodeId)->toBe('wh-bonded')
        ->and($command->destinationWarehouseId)->toBe('wh-bonded')
        ->and($command->currency)->toBe('USD')
        ->and($command->incoterm)->toBe('FOB')
        ->and($command->purchaseOrderNumber)->toBe('PO-IMP-001')
        ->and($command->purchaseOrderId)->toBe('01999000-0000-7000-8000-0000000c0900')
        // Plazo del régimen = hoy + 60 días.
        ->and($command->deadline)->toBe('2027-02-08')
        ->and($command->lines)->toBe([
            ['sku' => 'DIS-TV-55', 'quantity' => 10, 'unit_cost_cents' => 123450],
        ]);
});

it('no hace nada si el evento no es el de recepción de importación', function (): void {
    $bus = customsImportBus();
    $dispatcher = new OpenBondedEntryOnImportReceived($bus, obeImportFixedClock(), 60);

    $dispatcher->dispatch(customsImportMessage(['warehouse_id' => 'wh', 'lines' => []], 'otro.evento'));

    expect($bus->commands)->toBe([]);
});

it('no abre entrada si no hay líneas válidas o falta el almacén', function (): void {
    $bus = customsImportBus();
    $dispatcher = new OpenBondedEntryOnImportReceived($bus, obeImportFixedClock(), 60);

    $dispatcher->dispatch(customsImportMessage(['warehouse_id' => 'wh', 'lines' => [['sku' => 'X', 'accepted' => 0]]]));
    $dispatcher->dispatch(customsImportMessage(['lines' => [['sku' => 'X', 'accepted' => 5]]]));

    expect($bus->commands)->toBe([]);
});
