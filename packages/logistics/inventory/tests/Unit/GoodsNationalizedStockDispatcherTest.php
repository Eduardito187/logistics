<?php

declare(strict_types=1);

use Logistics\Inventory\Application\Command\ReceiveStock\ReceiveStock;
use Logistics\Inventory\Application\Subscriber\ReceiveStockOnGoodsReceived;
use Logistics\Inventory\Infrastructure\Dispatch\GoodsNationalizedStockDispatcher;
use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Outbox\Domain\ValueObject\OutboxMessageId;
use Logistics\Outbox\Domain\ValueObject\OutboxStatus;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * Adaptador customs.goods_nationalized → ReceiveStock (OLA III). Aplana la cabecera de la entrada aduanera
 * (almacén destino, modo owned, currency, trazabilidad por referencia de la importación) sobre cada línea
 * aceptada y despacha stock PROPIO disponible. PHP puro con un bus que captura los comandos. Reutiliza el
 * subscriber existente, sin crear otro.
 */

/**
 * CommandBus de prueba que acumula los comandos despachados por el adaptador de customs.
 *
 * @return CommandBus&object{commands: list<Command>}
 */
function inventoryCustomsBus(): CommandBus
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

/**
 * Construye un mensaje de outbox Pending de customs con el payload dado.
 *
 * @param array<string, mixed> $payload
 */
function inventoryCustomsMessage(array $payload, string $eventName = 'customs.goods_nationalized'): OutboxMessage
{
    $now = new DateTimeImmutable('2026-12-02T10:00:00+00:00');

    return OutboxMessage::restore(
        OutboxMessageId::generate(),
        Uuid::generate(),
        'customs.bonded_entry',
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
 * Payload PIN de customs (contrato acordado con el coordinador).
 *
 * @return array<string, mixed>
 */
function inventoryCustomsPayload(): array
{
    return [
        'bonded_entry_id' => Uuid::generate()->value,
        'reference' => 'BOND-000123',
        'warehouse_id' => 'wh-central',
        'fulfillment_mode' => 'owned',
        'owner_party_id' => null,
        'currency' => 'BOB',
        'goods_receipt_ref' => 'BOND-000123',
        'lines' => [
            ['sku' => 'DIS-TV-55', 'accepted' => 10, 'unit_cost_cents' => 123450, 'expires_at' => null],
            ['sku' => 'DIS-FRIDGE-10', 'accepted' => 4, 'unit_cost_cents' => 500000, 'expires_at' => '2027-06-30'],
        ],
    ];
}

it('ingresa el stock propio de cada línea aceptada de la importación con su trazabilidad', function (): void {
    $bus = inventoryCustomsBus();
    $dispatcher = new GoodsNationalizedStockDispatcher(new ReceiveStockOnGoodsReceived($bus));

    $dispatcher->dispatch(inventoryCustomsMessage(inventoryCustomsPayload()));

    expect($bus->commands)->toHaveCount(2);

    $first = $bus->commands[0];
    assert($first instanceof ReceiveStock);
    expect($first->warehouseId)->toBe('wh-central')
        ->and($first->sku)->toBe('DIS-TV-55')
        ->and($first->quantity)->toBe(10)
        ->and($first->fulfillmentMode)->toBe('owned')
        ->and($first->ownerPartyId)->toBeNull()
        ->and($first->sellerSkuRef)->toBeNull()
        ->and($first->unitCostCents)->toBe(123450)
        ->and($first->currency)->toBe('BOB')
        ->and($first->goodsReceiptRef)->toBe('BOND-000123')
        ->and($first->expiresAt)->toBeNull();

    $second = $bus->commands[1];
    assert($second instanceof ReceiveStock);
    expect($second->sku)->toBe('DIS-FRIDGE-10')
        ->and($second->quantity)->toBe(4)
        ->and($second->unitCostCents)->toBe(500000)
        ->and($second->expiresAt)->toBe('2027-06-30');
});

it('aplica owned/BOB por defecto y 0 de costo cuando el payload no los trae', function (): void {
    $bus = inventoryCustomsBus();
    $dispatcher = new GoodsNationalizedStockDispatcher(new ReceiveStockOnGoodsReceived($bus));

    $dispatcher->dispatch(inventoryCustomsMessage([
        'reference' => 'BOND-000999',
        'warehouse_id' => 'wh-central',
        'lines' => [['sku' => 'DIS-1', 'accepted' => 3]],
    ]));

    $command = $bus->commands[0];
    assert($command instanceof ReceiveStock);
    expect($command->fulfillmentMode)->toBe('owned')
        ->and($command->ownerPartyId)->toBeNull()
        ->and($command->currency)->toBe('BOB')
        ->and($command->unitCostCents)->toBe(0)
        // Sin goods_receipt_ref explícito, la trazabilidad cae a la referencia de la importación.
        ->and($command->goodsReceiptRef)->toBe('BOND-000999');
});

it('ignora líneas con accepted <= 0, sin sku o que no son arrays', function (): void {
    $bus = inventoryCustomsBus();
    $dispatcher = new GoodsNationalizedStockDispatcher(new ReceiveStockOnGoodsReceived($bus));

    $dispatcher->dispatch(inventoryCustomsMessage([
        'reference' => 'BOND-000100',
        'warehouse_id' => 'wh-central',
        'lines' => [
            ['sku' => 'DIS-1', 'accepted' => 0],
            ['sku' => 'DIS-2'],
            ['accepted' => 5],
            'no-es-array',
            ['sku' => 'DIS-3', 'accepted' => 7],
        ],
    ]));

    expect($bus->commands)->toHaveCount(1);
    $command = $bus->commands[0];
    assert($command instanceof ReceiveStock);
    expect($command->sku)->toBe('DIS-3')
        ->and($command->quantity)->toBe(7);
});

it('no hace nada cuando el evento no es customs.goods_nationalized', function (): void {
    $bus = inventoryCustomsBus();
    $dispatcher = new GoodsNationalizedStockDispatcher(new ReceiveStockOnGoodsReceived($bus));

    $dispatcher->dispatch(inventoryCustomsMessage(inventoryCustomsPayload(), 'otro.evento'));

    expect($bus->commands)->toBe([]);
});

it('no hace nada cuando lines no es un array', function (): void {
    $bus = inventoryCustomsBus();
    $dispatcher = new GoodsNationalizedStockDispatcher(new ReceiveStockOnGoodsReceived($bus));

    $dispatcher->dispatch(inventoryCustomsMessage([
        'reference' => 'BOND-000100',
        'warehouse_id' => 'wh-central',
        'lines' => 'no-es-array',
    ]));

    expect($bus->commands)->toBe([]);
});
