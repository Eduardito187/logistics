<?php

declare(strict_types=1);

namespace Logistics\Notifications\Presentation\Http\Support;

use Illuminate\Http\Request;

/**
 * Resuelve la clave del cliente (`customer_key`) que el CANAL declara representar, en la puerta `channels`.
 *
 * Replica EXACTO el patrón de las otras puertas channels (p. ej. `Commerce\Orders\...\GetOrderController`):
 * el cliente viaja en el header `X-Customer-Id` y, como respaldo, en el query `customer_id`. NUNCA sale del
 * body: el canal declara a quién representa, el cuerpo del request no puede suplantarlo. Devuelve null si el
 * canal no declaró cliente (entonces no hay preferencias «propias» que leer o escribir).
 */
final class ChannelCustomer
{
    public static function keyFrom(Request $request): ?string
    {
        foreach ([$request->header('X-Customer-Id'), $request->query('customer_id')] as $value) {
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }
}
