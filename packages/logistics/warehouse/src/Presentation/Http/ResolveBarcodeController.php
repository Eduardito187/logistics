<?php

declare(strict_types=1);

namespace Logistics\Warehouse\Presentation\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Warehouse\Application\Query\ResolveBarcode\ResolveBarcode;

/**
 * GET /app/warehouse/resolve-barcode?code=... — resolver un código de barras escaneado a su producto (W-055).
 *
 * Lo consume el scanner al preparar/recibir para validar que el código leído corresponde a un producto
 * conocido y mostrar su nombre. Es una CONSULTA abierta (como el lookup de pedidos): no lleva nodo ni
 * alcance. Devuelve el SKU y la etiqueta legible «Nombre (SKU)»; 404 si el código no está mapeado.
 */
final class ResolveBarcodeController extends WarehouseAppController
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var array{code: string} $data */
        $data = $request->validate([
            'code' => ['required', 'string', 'max:120'],
        ]);

        $sku = $this->queryBus->ask(new ResolveBarcode($data['code']));

        if (!is_string($sku) || $sku === '') {
            return $this->problem(
                'barcode_not_found',
                'That barcode does not match any known product.',
                404,
            );
        }

        return new JsonResponse(['data' => [
            'barcode' => $data['code'],
            'sku' => $sku,
            'product_label' => $this->productLabel($sku),
        ]], 200);
    }
}
