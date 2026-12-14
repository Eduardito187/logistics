<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Shared\Domain\ValueObject\Uuid;
use Logistics\Shipments\Application\Query\GetOrderDispatchFacts\GetOrderDispatchFacts;
use Logistics\Shipments\Application\Query\GetShipmentDestinationNode\GetShipmentDestinationNode;
use Logistics\Shipments\Application\ReadModel\ShipmentDispatchFactView;

/**
 * Lado de lectura de los hechos de despacho de `shipments` que consume la puerta de ejecución por el QueryBus
 * (envíos del pedido para asignar camión; nodo destino para el alcance por tienda del POD). Es la misma
 * forma primitiva que antes leía esa Presentation directo sobre la tabla.
 */
beforeEach(function (): void {
    // Sin preparación extra: cada caso siembra su propio envío. El guardia de abajo salta la suite si no hay
    // PostgreSQL real (las lecturas de despacho son SQL contra la base logistics_test).
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

function dispatchFactsShipment(string $orderNumber, ?string $destinationNodeId = null): string
{
    $id = Uuid::generate()->value;
    DB::table('shipments')->insert([
        'id' => $id,
        'source' => 'test',
        'external_id' => $orderNumber,
        'order_reference' => $orderNumber,
        'customer_name' => 'Cliente Demo',
        'address_text' => 'Av. Siempre Viva 123',
        'address_confidence' => 90,
        'address_confidence_level' => 'high',
        'destination_node_id' => $destinationNodeId,
        'status' => 'PLANNED',
        'fulfillment_mode' => 'owned',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $id;
}

it('devuelve los hechos de despacho de los envíos de un pedido (uno por destino)', function (): void {
    $order = 'DISPATCH-FACTS-01';
    $shipmentId = dispatchFactsShipment($order);

    /** @var list<ShipmentDispatchFactView> $facts */
    $facts = app(QueryBus::class)->ask(new GetOrderDispatchFacts($order));

    expect($facts)->toHaveCount(1)
        ->and($facts[0])->toBeInstanceOf(ShipmentDispatchFactView::class)
        ->and($facts[0]->shipmentId)->toBe($shipmentId)
        ->and($facts[0]->customerName)->toBe('Cliente Demo')
        ->and($facts[0]->addressText)->toBe('Av. Siempre Viva 123')
        ->and($facts[0]->status)->toBe('PLANNED');
});

it('devuelve lista vacía si el pedido no tiene envíos', function (): void {
    expect(app(QueryBus::class)->ask(new GetOrderDispatchFacts('NO-EXISTE-999')))->toBe([]);
});

it('devuelve el nodo destino de un envío, o null si no tiene', function (): void {
    $node = Uuid::generate()->value;
    $withNode = dispatchFactsShipment('DISPATCH-FACTS-02', $node);
    $withoutNode = dispatchFactsShipment('DISPATCH-FACTS-03');

    expect(app(QueryBus::class)->ask(new GetShipmentDestinationNode($withNode)))->toBe($node)
        ->and(app(QueryBus::class)->ask(new GetShipmentDestinationNode($withoutNode)))->toBeNull()
        ->and(app(QueryBus::class)->ask(new GetShipmentDestinationNode(Uuid::generate()->value)))->toBeNull();
});
