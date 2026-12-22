<?php

declare(strict_types=1);

namespace Logistics\Inventory\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Inventory\Application\Query\ListLogicalOnHandByWarehouse\ListLogicalOnHandByWarehouse;
use Logistics\Inventory\Application\ReadModel\LogicalOnHandView;
use Logistics\Inventory\Presentation\Http\ApiController;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * On-hand LÓGICO por SKU de un almacén (sumando todos los dueños), para la reconciliación físico↔lógico
 * (OLA II). Solo LECTURA. Requiere `warehouse_id`.
 *
 * Paginación por KEYSET sobre el sku: `after_sku` (cursor; último sku de la página previa) y `limit`
 * (tamaño de página, acotado) permiten recorrer TODOS los SKUs sin que un límite fijo trunque la lectura.
 */
final class GetLogicalOnHandController extends ApiController
{
    public function __construct(
        private readonly QueryBus $queries,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        return $this->guard(function () use ($request): JsonResponse {
            $warehouseId = $request->string('warehouse_id')->toString();
            if ($warehouseId === '') {
                return $this->error('validation_error', "El parámetro 'warehouse_id' es obligatorio.", 422);
            }

            // Cursor keyset y tamaño de página (acotado a 1..1000) para recorrer sin truncado silencioso.
            $afterSku = $request->string('after_sku')->toString();
            $limit = max(1, min(1000, $request->integer('limit', 1000)));

            /** @var list<LogicalOnHandView> $rows */
            $rows = $this->queries->ask(new ListLogicalOnHandByWarehouse(
                warehouseId: $warehouseId,
                limit: $limit,
                afterSku: $afterSku !== '' ? $afterSku : null,
            ));

            return $this->data(array_map(static fn (LogicalOnHandView $v): array => $v->toArray(), $rows));
        });
    }
}
