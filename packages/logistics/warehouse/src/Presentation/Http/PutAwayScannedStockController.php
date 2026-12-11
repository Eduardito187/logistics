<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Warehouse\Application\Command\PutAwayScannedStock\PutAwayScannedStock;
use Logistics\Warehouse\Application\Query\ResolveBarcode\ResolveBarcode;

/**
 * POST /app/warehouse/put-away — UBICAR (put-away) stock recién recibido, por escaneo (puerta app).
 *
 * El operario escanea el CÓDIGO DE FÁBRICA del producto y la ubicación destino, y declara la cantidad; el
 * comando resuelve el código a su SKU y suma la cantidad en esa ubicación. El slotting automático
 * (sugerencia de bin) es otra pieza: acá la ubicación destino es explícita.
 *
 * Alcance por nodo (W-058): el operario solo ubica en su ciudad. Idempotencia: el reenvío del mismo escaneo
 * ya se deduplica a nivel HTTP por la cabecera `Idempotency-Key` (middleware `idempotency` de la puerta app).
 *
 * Pendiente Ola 1 (W-019/W-020): idempotencia a nivel del comando (clave estable del movimiento) para blindar el
 * reintento aun sin la cabecera.
 */
final class PutAwayScannedStockController extends WarehouseAppController
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var array{barcode: string, node_id: string, location_id: string, quantity: int, reason?: string|null} $data */
        $data = $request->validate([
            'barcode' => ['required', 'string', 'max:120'],
            'node_id' => ['required', 'uuid'],
            'location_id' => ['required', 'uuid'],
            'quantity' => ['required', 'integer', 'min:1'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:120'],
        ]);

        if (($denied = $this->guardNode($request, $data['node_id'])) !== null) {
            return $denied;
        }

        $reason = isset($data['reason']) && trim((string) $data['reason']) !== '' ? trim((string) $data['reason']) : null;

        $this->commandBus->dispatch(new PutAwayScannedStock(
            barcode: $data['barcode'],
            nodeId: $data['node_id'],
            locationId: $data['location_id'],
            quantity: $data['quantity'],
            reason: $reason,
        ));

        // Eco del SKU resuelto para que el scanner confirme QUÉ ubicó (nombre + SKU, nunca "bulto").
        $sku = $this->queryBus->ask(new ResolveBarcode($data['barcode']));

        return new JsonResponse(['data' => [
            'barcode' => $data['barcode'],
            'sku' => $sku,
            'product_label' => $this->productLabel(is_string($sku) ? $sku : null),
            'node_id' => $data['node_id'],
            'location_id' => $data['location_id'],
            'quantity' => $data['quantity'],
        ]], 200);
    }
}
