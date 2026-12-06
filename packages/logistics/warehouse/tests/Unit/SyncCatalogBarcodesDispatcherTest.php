<?php

declare(strict_types=1);

use Logistics\Outbox\Domain\OutboxMessage;
use Logistics\Outbox\Domain\ValueObject\OutboxMessageId;
use Logistics\Outbox\Domain\ValueObject\OutboxStatus;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Warehouse\Application\Command\RegisterProductBarcode\RegisterProductBarcode;
use Logistics\Warehouse\Infrastructure\Dispatch\SyncCatalogBarcodesDispatcher;

const SYNCBARCODETEST_GTIN = '7891234567890';

/**
 * Adaptador de outbox catalog.product_barcodes_changed → RegisterProductBarcode. Por cada GTIN del producto
 * despacha un comando (barcode = gtin, sku = sku concreto; cae a canonical_sku si falta). PHP puro: un
 * CommandBus que captura los comandos despachados, sin tocar la base. Cubre el happy-path (payload PIN),
 * el filtrado de entradas sin gtin y el respaldo al SKU canónico.
 */

/**
 * CommandBus de prueba que acumula TODOS los comandos despachados.
 *
 * @return CommandBus&object{commands: list<Command>}
 */
function warehouseCollectingBus(): CommandBus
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
 * Construye un mensaje de outbox Pending con el nombre de evento y el payload dados.
 *
 * @param array<string, mixed> $payload
 */
function warehouseCatalogOutboxMessage(string $eventName, array $payload): OutboxMessage
{
    $now = new DateTimeImmutable('2026-12-02T10:00:00+00:00');

    return OutboxMessage::restore(
        OutboxMessageId::generate(),
        Uuid::generate(),
        'catalog.product',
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

it('despacha un RegisterProductBarcode por cada entrada con el gtin y el sku correctos', function (): void {
    $bus = warehouseCollectingBus();
    $dispatcher = new SyncCatalogBarcodesDispatcher($bus);

    // Payload PIN del contrato de entrada (2 barcodes).
    $dispatcher->dispatch(warehouseCatalogOutboxMessage('catalog.product_barcodes_changed', [
        'canonical_sku' => 'DIS-WASH-900',
        'barcodes' => [
            ['gtin' => SYNCBARCODETEST_GTIN, 'pack_level' => 'each', 'sku' => 'DIS-WASH-900'],
            ['gtin' => '7891234567891', 'pack_level' => 'case', 'sku' => 'DIS-WASH-900-CASE'],
        ],
    ]));

    expect($bus->commands)->toHaveCount(2);

    $first = $bus->commands[0];
    assert($first instanceof RegisterProductBarcode);
    expect($first->barcode)->toBe(SYNCBARCODETEST_GTIN)
        ->and($first->sku)->toBe('DIS-WASH-900')
        ->and($first->nodeId)->toBeNull();

    $second = $bus->commands[1];
    assert($second instanceof RegisterProductBarcode);
    expect($second->barcode)->toBe('7891234567891')
        ->and($second->sku)->toBe('DIS-WASH-900-CASE');
});

it('ignora las entradas sin gtin', function (): void {
    $bus = warehouseCollectingBus();
    $dispatcher = new SyncCatalogBarcodesDispatcher($bus);

    $dispatcher->dispatch(warehouseCatalogOutboxMessage('catalog.product_barcodes_changed', [
        'canonical_sku' => 'DIS-WASH-900',
        'barcodes' => [
            ['pack_level' => 'each', 'sku' => 'DIS-WASH-900'],
            ['gtin' => '', 'sku' => 'DIS-WASH-900'],
            'no-es-array',
            ['gtin' => '7891234567899', 'sku' => 'DIS-WASH-900'],
        ],
    ]));

    expect($bus->commands)->toHaveCount(1);
    $command = $bus->commands[0];
    assert($command instanceof RegisterProductBarcode);
    expect($command->barcode)->toBe('7891234567899')
        ->and($command->sku)->toBe('DIS-WASH-900');
});

it('usa el canonical_sku como respaldo cuando la entrada no trae sku', function (): void {
    $bus = warehouseCollectingBus();
    $dispatcher = new SyncCatalogBarcodesDispatcher($bus);

    $dispatcher->dispatch(warehouseCatalogOutboxMessage('catalog.product_barcodes_changed', [
        'canonical_sku' => 'DIS-WASH-900',
        'barcodes' => [
            ['gtin' => SYNCBARCODETEST_GTIN, 'pack_level' => 'each'],
        ],
    ]));

    expect($bus->commands)->toHaveCount(1);
    $command = $bus->commands[0];
    assert($command instanceof RegisterProductBarcode);
    expect($command->barcode)->toBe(SYNCBARCODETEST_GTIN)
        ->and($command->sku)->toBe('DIS-WASH-900');
});

it('no hace nada cuando el evento no es catalog.product_barcodes_changed', function (): void {
    $bus = warehouseCollectingBus();
    $dispatcher = new SyncCatalogBarcodesDispatcher($bus);

    $dispatcher->dispatch(warehouseCatalogOutboxMessage('otro.evento', [
        'canonical_sku' => 'DIS-WASH-900',
        'barcodes' => [['gtin' => SYNCBARCODETEST_GTIN, 'sku' => 'DIS-WASH-900']],
    ]));

    expect($bus->commands)->toBe([]);
});

it('no hace nada cuando barcodes no es un array', function (): void {
    $bus = warehouseCollectingBus();
    $dispatcher = new SyncCatalogBarcodesDispatcher($bus);

    $dispatcher->dispatch(warehouseCatalogOutboxMessage('catalog.product_barcodes_changed', [
        'canonical_sku' => 'DIS-WASH-900',
        'barcodes' => 'no-es-array',
    ]));

    expect($bus->commands)->toBe([]);
});
