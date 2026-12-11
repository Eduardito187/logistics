<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Warehouse\Application\Command\ReservePick\ReservePick;

/**
 * POST /app/warehouse/picks — RESERVAR una cantidad de un SKU en una ubicación para un pick en curso.
 *
 * Compromete la cantidad (deja de estar disponible) sin sacarla del estante. Clave natural: ubicación + SKU.
 * Alcance por nodo (W-058) derivado de la ubicación.
 *
 * Pendiente Ola 1 (W-019/W-020): el comando aún NO acepta referencia de pick/orden ni idempotencia propia; se
 * expone lo que hay. El reenvío ya se deduplica a nivel HTTP por `Idempotency-Key` (puerta app). La
 * referencia de pick (`pick_ref`) y la idempotencia del movimiento llegan en Ola 1, sin rediseñar el comando.
 */
final class ReservePickController extends WarehouseAppController
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var array{location_id: string, sku: string, quantity: int} $data */
        $data = $request->validate([
            'location_id' => ['required', 'uuid'],
            'sku' => ['required', 'string', 'max:120'],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        if (($denied = $this->guardLocation($request, $data['location_id'])) !== null) {
            return $denied;
        }

        $this->commandBus->dispatch(new ReservePick(
            locationId: $data['location_id'],
            sku: $data['sku'],
            quantity: $data['quantity'],
        ));

        return new JsonResponse(['data' => [
            'location_id' => $data['location_id'],
            'sku' => $data['sku'],
            'product_label' => $this->productLabel($data['sku']),
            'quantity' => $data['quantity'],
            'action' => 'reserved',
        ]], 200);
    }
}
