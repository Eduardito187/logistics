<?php

declare(strict_types=1);

use Commerce\Orders\Infrastructure\Persistence\Eloquent\Model\OrderRecord;
use Logistics\Shared\Domain\ValueObject\Uuid;

/**
 * IDOR en GET /api/v1/channels/orders/{order}: el canal (web / app de clientes / call center) solo puede leer
 * SUS pedidos. El cliente que el canal representa viaja en `X-Customer-Id` (respaldo: query `customer_id`) y
 * debe coincidir con el `customer_id` del pedido. Un pedido ajeno —o pedir sin declarar cliente— responde 404
 * IDÉNTICO al inexistente (no revela su existencia). Contra PostgreSQL (base logistics_test).
 */
beforeEach(function (): void {
    // Se omite la autenticación de canal y el rate limit de la puerta para ejercitar el controller en sí.
    $this->withoutMiddleware();
})->skip(
    env('DB_CONNECTION') !== 'pgsql',
    'Requiere PostgreSQL (base logistics_test). Correr dentro de los containers.',
);

/** Pedido persistido con ese cliente (o invitado si es null); devuelve su id. */
function gocOrder(?string $customerId): string
{
    return OrderRecord::factory()->create(['customer_id' => $customerId])->id;
}

it('devuelve el pedido cuando el cliente declarado es su dueño', function (): void {
    $customerId = Uuid::generate()->value;
    $orderId = gocOrder($customerId);

    test()->getJson('/api/v1/channels/orders/'.$orderId, ['X-Customer-Id' => $customerId])
        ->assertOk()
        ->assertJsonPath('data.id', $orderId)
        ->assertJsonPath('data.customer_id', $customerId);
});

it('responde 404 cuando el pedido es de otro cliente (sin revelar que existe)', function (): void {
    $orderId = gocOrder(Uuid::generate()->value);
    $otherCustomer = Uuid::generate()->value;

    test()->getJson('/api/v1/channels/orders/'.$orderId, ['X-Customer-Id' => $otherCustomer])
        ->assertStatus(404)
        ->assertJsonPath('code', 'order_not_found')
        ->assertJsonPath('error.code', 'order_not_found');
});

it('responde 404 cuando no se declara cliente alguno', function (): void {
    $orderId = gocOrder(Uuid::generate()->value);

    test()->getJson('/api/v1/channels/orders/'.$orderId)
        ->assertStatus(404)
        ->assertJsonPath('code', 'order_not_found');
});

it('responde 404 idéntico para un pedido inexistente', function (): void {
    test()->getJson('/api/v1/channels/orders/'.Uuid::generate()->value, ['X-Customer-Id' => Uuid::generate()->value])
        ->assertStatus(404)
        ->assertJsonPath('code', 'order_not_found');
});

it('acepta el cliente también por el query customer_id', function (): void {
    $customerId = Uuid::generate()->value;
    $orderId = gocOrder($customerId);

    test()->getJson('/api/v1/channels/orders/'.$orderId.'?customer_id='.$customerId)
        ->assertOk()
        ->assertJsonPath('data.id', $orderId);
});
