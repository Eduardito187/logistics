<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Warehouse\Application\Command\RecordCycleCount\RecordCycleCount;

/**
 * POST /app/warehouse/cycle-count — registrar un conteo cíclico (lectura física) de un SKU en una ubicación.
 *
 * El operario cuenta físicamente y declara la cantidad; el comando compara con la del sistema y, si difiere,
 * reconcilia el inventario. El conteo SIEMPRE queda como historial de auditoría, aun sin diferencia.
 *
 * El actor que contó (`countedBy`) se toma del TOKEN Sanctum, NUNCA del cuerpo (misma raíz que el bug W-044,
 * ver memoria `scan-actor-from-sanctum-token`). Alcance por nodo (W-058): el nodo se deriva de la ubicación.
 */
final class RecordCycleCountController extends WarehouseAppController
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var array{location_id: string, sku: string, counted_quantity: int} $data */
        $data = $request->validate([
            'location_id' => ['required', 'uuid'],
            'sku' => ['required', 'string', 'max:120'],
            'counted_quantity' => ['required', 'integer', 'min:0'],
        ]);

        if (($denied = $this->guardLocation($request, $data['location_id'])) !== null) {
            return $denied;
        }

        $countedBy = $this->actorId($request);

        $this->commandBus->dispatch(new RecordCycleCount(
            locationId: $data['location_id'],
            sku: $data['sku'],
            countedQuantity: $data['counted_quantity'],
            countedBy: $countedBy,
        ));

        return new JsonResponse(['data' => [
            'location_id' => $data['location_id'],
            'sku' => $data['sku'],
            'product_label' => $this->productLabel($data['sku']),
            'counted_quantity' => $data['counted_quantity'],
            'counted_by' => $countedBy,
        ]], 200);
    }
}
