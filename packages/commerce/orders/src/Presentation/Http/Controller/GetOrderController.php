<?php

declare(strict_types=1);

namespace Commerce\Orders\Presentation\Http\Controller;

use Commerce\Orders\Application\Query\GetOrder\GetOrder;
use Commerce\Orders\Application\ReadModel\OrderView;
use Commerce\Orders\Presentation\Http\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Devuelve una orden por su id (consulta GetOrder) en la puerta `channels`.
 *
 * El canal (web / app de clientes / call center) solo puede leer SUS pedidos: el pedido debe pertenecer al
 * cliente que el canal declara representar. El cliente viaja en el header `X-Customer-Id` (respaldo: el query
 * `customer_id`), el mismo id con que se creó el pedido (`PlaceOrder.customer_id`). Pedir un pedido ajeno —o
 * pedir sin declarar cliente— responde 404 IDÉNTICO al de un pedido inexistente, para no revelar su
 * existencia (evita el IDOR por enumeración de ids).
 */
final class GetOrderController extends ApiController
{
    public function __construct(
        private readonly QueryBus $queries,
    ) {}

    public function __invoke(Request $request, string $orderId): JsonResponse
    {
        return $this->guard(function () use ($request, $orderId): JsonResponse {
            /** @var OrderView|null $order */
            $order = $this->queries->ask(new GetOrder(orderId: $orderId));

            // El pedido es «de este canal» solo si su cliente coincide con el declarado. Cualquier otro caso
            // (no existe, es de otro cliente, es de invitado sin cliente, o no se declaró cliente) → 404 único.
            $customerId = $this->claimedCustomerId($request);
            if ($order === null || $customerId === null || $order->customerId !== $customerId) {
                return $this->error('order_not_found', 'No order found for the given identifier.', 404);
            }

            return $this->data($order->toArray());
        });
    }

    /**
     * Cliente que el canal declara representar: header `X-Customer-Id` y, como respaldo, el query `customer_id`.
     * Devuelve null si no se declaró (entonces no hay pedido «propio» que leer).
     */
    private function claimedCustomerId(Request $request): ?string
    {
        foreach ([$request->header('X-Customer-Id'), $request->query('customer_id')] as $value) {
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }
}
