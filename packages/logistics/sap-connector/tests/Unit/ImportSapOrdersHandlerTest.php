<?php

declare(strict_types=1);

use Logistics\SapConnector\Application\Command\ImportSapOrders\ImportSapOrders;
use Logistics\SapConnector\Application\Command\ImportSapOrders\ImportSapOrdersHandler;
use Logistics\SapConnector\Domain\Contract\MaterialMappingRepository;
use Logistics\SapConnector\Domain\Contract\SapClient;
use Logistics\SapConnector\Domain\Model\MaterialMapping;
use Logistics\SapConnector\Domain\Model\SapNotification;
use Logistics\SapConnector\Domain\Model\StockTransfer;
use Logistics\SapConnector\Domain\ValueObject\MaterialMappingId;
use Logistics\SapConnector\Domain\ValueObject\SapCenter;
use Logistics\SapConnector\Domain\ValueObject\SapMaterial;
use Logistics\SapConnector\Domain\ValueObject\SapResponse;
use Logistics\SapConnector\Domain\ValueObject\SapWarehouse;
use Logistics\Shared\Application\Command\Command;
use Logistics\Shared\Application\Command\CommandBus;
use Logistics\Shipments\Application\Command\ReceiveShipment\ReceiveShipment;

/**
 * El conector cierra el circuito OMS (OLA 6.1, modo transicional — D4: la plataforma NO depende de SAP):
 * cada pedido leído de SAP se ingresa como envío real por el bus, con una clave de idempotencia estable
 * (source='SAP', externalId = correlativo del pedido SAP), de modo que reimportar no duplica.
 */

/** Cliente SAP que devuelve las filas crudas dadas; el resto del puerto no se usa en la importación. */
function sapClientReturning(array $orders): SapClient
{
    return new class($orders) implements SapClient
    {
        /** @param list<array<string, mixed>> $orders */
        public function __construct(private readonly array $orders) {}

        public function pushStockTransfer(StockTransfer $transfer): void
        {
            throw new RuntimeException('no debería invocarse al importar pedidos');
        }

        public function fetchOrders(): array
        {
            return $this->orders;
        }

        public function notifyEvent(SapNotification $notification): SapResponse
        {
            throw new RuntimeException('no debería invocarse al importar pedidos');
        }
    };
}

/** Mapa de traducción que resuelve cada material SAP a un sku propio determinista. */
function materialMappingRepositoryFor(): MaterialMappingRepository
{
    return new class implements MaterialMappingRepository
    {
        public function nextIdentity(): MaterialMappingId
        {
            return MaterialMappingId::generate();
        }

        public function save(MaterialMapping $mapping): void {}

        public function findBySku(string $sku): ?MaterialMapping
        {
            return null;
        }

        public function findByMaterial(SapMaterial $material): ?MaterialMapping
        {
            // El sku propio se deriva del material SAP: MAT-100 → SKU-100.
            $sku = 'SKU-'.substr($material->value, -3);

            return MaterialMapping::define(
                MaterialMappingId::generate(),
                $sku,
                $material,
                SapCenter::of('C001'),
                SapWarehouse::of('A01'),
            );
        }

        public function all(): array
        {
            return [];
        }
    };
}

/** Bus que captura los comandos despachados, para inspeccionarlos. */
function capturingSapBus(): CommandBus
{
    return new class implements CommandBus
    {
        /** @var list<Command> */
        public array $dispatched = [];

        public function dispatch(Command $command): void
        {
            $this->dispatched[] = $command;
        }
    };
}

/**
 * Bus idempotente que emula el contrato de ReceiveShipment (idempotente por (source, externalId), probado
 * en el suite de shipments): un envío por clave, el reenvío de la misma clave no crea otro.
 */
function idempotentSapBus(): CommandBus
{
    return new class implements CommandBus
    {
        /** @var array<string, true> claves (source|externalId) ya ingresadas */
        public array $created = [];

        public function dispatch(Command $command): void
        {
            if (!$command instanceof ReceiveShipment) {
                return;
            }
            $this->created[$command->source.'|'.$command->externalId] = true;
        }
    };
}

/** @return list<array<string, mixed>> dos pedidos SAP de ejemplo, cada uno con dos líneas */
function sampleSapOrders(): array
{
    return [
        [
            'order_ref' => '100000701',
            'customer_name' => 'Ana Cliente',
            'address_text' => 'Av. Siempre Viva 742',
            'address_reference' => 'Portón azul',
            'lines' => [
                ['material' => 'MAT-100', 'description' => 'Taladro percutor', 'quantity' => 1],
                ['material' => 'MAT-205', 'description' => 'Juego de brocas', 'quantity' => 3],
            ],
        ],
        [
            'order_ref' => '100000702',
            'customer_name' => 'Caro Cliente',
            'address_text' => 'Calle Hogar 1',
            'address_reference' => null,
            'lines' => [
                ['material' => 'MAT-310', 'description' => 'Escalera', 'quantity' => 1],
            ],
        ],
    ];
}

it('importar N pedidos de SAP despacha N ReceiveShipment, con producto nombre+SKU y referencia legible', function (): void {
    $bus = capturingSapBus();
    $handler = new ImportSapOrdersHandler(
        sapClientReturning(sampleSapOrders()),
        materialMappingRepositoryFor(),
        $bus,
    );

    $handler->handle(new ImportSapOrders);

    $received = array_values(array_filter(
        $bus->dispatched,
        static fn (Command $c): bool => $c instanceof ReceiveShipment,
    ));
    expect($received)->toHaveCount(2);

    $byExternal = [];
    foreach ($received as $cmd) {
        assert($cmd instanceof ReceiveShipment);
        $byExternal[$cmd->externalId] = $cmd;
    }

    // Clave de idempotencia y referencia legible: ambas son el correlativo externo del pedido SAP.
    expect($byExternal)->toHaveKeys(['100000701', '100000702']);
    foreach ($received as $cmd) {
        assert($cmd instanceof ReceiveShipment);
        expect($cmd->source)->toBe('SAP')
            ->and($cmd->orderReference)->toBe($cmd->externalId);
    }

    // El primer pedido entra con sus dos líneas, cada una con sku propio y nombre de producto (nunca vacío).
    $first = $byExternal['100000701'];
    expect($first->customerName)->toBe('Ana Cliente')
        ->and($first->addressText)->toBe('Av. Siempre Viva 742')
        ->and($first->addressReference)->toBe('Portón azul')
        ->and($first->lines)->toHaveCount(2)
        ->and($first->lines[0]->sku)->toBe('SKU-100')
        ->and($first->lines[0]->productName)->toBe('Taladro percutor')
        ->and($first->lines[0]->quantity)->toBe(1)
        ->and($first->lines[1]->sku)->toBe('SKU-205')
        ->and($first->lines[1]->quantity)->toBe(3);
});

it('un pedido SAP con centro destino lleva ese código como destinationNodeCode; sin centro, null', function (): void {
    $bus = capturingSapBus();
    $handler = new ImportSapOrdersHandler(
        sapClientReturning([
            // Con centro destino (retiro en tienda / traspaso): el código SAP viaja como destinationNodeCode.
            [
                'order_ref' => '100000801',
                'customer_name' => 'Ana Cliente',
                'address_text' => 'Tienda Central',
                'address_reference' => null,
                'destination_center' => 'C001',
                'lines' => [
                    ['material' => 'MAT-100', 'description' => 'Taladro', 'quantity' => 1],
                ],
            ],
            // Sin centro destino: pedido a domicilio, destinationNodeCode = null (comportamiento actual).
            [
                'order_ref' => '100000802',
                'customer_name' => 'Caro Cliente',
                'address_text' => 'Calle Hogar 1',
                'address_reference' => null,
                'lines' => [
                    ['material' => 'MAT-205', 'description' => 'Brocas', 'quantity' => 2],
                ],
            ],
            // Centro destino vacío: tolerante, cae a null (no rompe el ingreso).
            [
                'order_ref' => '100000803',
                'customer_name' => 'Juan Cliente',
                'address_text' => 'Calle Hogar 2',
                'address_reference' => null,
                'destination_center' => '   ',
                'lines' => [
                    ['material' => 'MAT-310', 'description' => 'Escalera', 'quantity' => 1],
                ],
            ],
        ]),
        materialMappingRepositoryFor(),
        $bus,
    );

    $handler->handle(new ImportSapOrders);

    $byExternal = [];
    foreach ($bus->dispatched as $cmd) {
        assert($cmd instanceof ReceiveShipment);
        $byExternal[$cmd->externalId] = $cmd;
    }

    expect($byExternal['100000801']->destinationNodeCode)->toBe('C001')
        ->and($byExternal['100000802']->destinationNodeCode)->toBeNull()
        ->and($byExternal['100000803']->destinationNodeCode)->toBeNull();
});

it('reimportar los mismos pedidos no duplica envíos (clave estable source=SAP + correlativo SAP)', function (): void {
    $bus = idempotentSapBus();

    // Dos importaciones idénticas, como si el job de la cola `sap` corriera dos veces.
    foreach (range(1, 2) as $ignored) {
        $handler = new ImportSapOrdersHandler(
            sapClientReturning(sampleSapOrders()),
            materialMappingRepositoryFor(),
            $bus,
        );
        $handler->handle(new ImportSapOrders);
    }

    // Dos pedidos SAP distintos ⇒ dos envíos únicos, no cuatro.
    expect($bus->created)->toHaveCount(2)
        ->and($bus->created)->toHaveKeys(['SAP|100000701', 'SAP|100000702']);
});
