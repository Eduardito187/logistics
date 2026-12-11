<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Warehouse\Application\Command\ReleasePickReservation\ReleasePickReservation;

/**
 * POST /app/warehouse/picks/release — LIBERAR una reserva de pick sin confirmar (pick cancelado/reprogramado).
 *
 * La cantidad vuelve a estar disponible, sin tocar la cantidad vigente (la mercadería nunca dejó el estante).
 * Clave natural: ubicación + SKU. Alcance por nodo (W-058) derivado de la ubicación.
 *
 * Pendiente Ola 1 (W-019/W-020): el comando aún NO acepta referencia de pick/orden ni idempotencia propia; se
 * expone lo que hay (dedupe HTTP por `Idempotency-Key`).
 */
final class ReleasePickReservationController extends WarehouseAppController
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

        $this->commandBus->dispatch(new ReleasePickReservation(
            locationId: $data['location_id'],
            sku: $data['sku'],
            quantity: $data['quantity'],
        ));

        return new JsonResponse(['data' => [
            'location_id' => $data['location_id'],
            'sku' => $data['sku'],
            'product_label' => $this->productLabel($data['sku']),
            'quantity' => $data['quantity'],
            'action' => 'released',
        ]], 200);
    }
}
