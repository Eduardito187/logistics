<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\App;

use App\Http\Controllers\Controller;
use App\Http\Support\ApiPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Shared\Application\Query\QueryBus;
use Logistics\Warehouse\Application\Query\GetLocationsForSku\GetLocationsForSku;
use Logistics\Warehouse\Application\ReadModel\SkuLocationView;

/**
 * "Dónde está" un SKU para la app (OLA VI, F11.2): GET /app/warehouse/locations?sku=...&node_id=...
 *
 * Devuelve las ubicaciones donde está el SKU con su ruta física legible (`path_label`, p. ej. "A · 01 · 03 ·
 * B") y las coordenadas del bin (pueden ser null si no fue mapeado), para que la app muestre dónde está y
 * pinte un mini-mapa. Lectura por el QueryBus (CQRS); respuesta {data, meta} estándar. Errores RFC 7807 vía
 * el renderer de validación (puerta app, appBearer).
 */
final class WarehouseLocationsController extends Controller
{
    /** Tope de ubicaciones a materializar: un SKU vive en pocas ubicaciones (cardinalidad acotada). */
    private const int FETCH_LIMIT = 500;

    public function __construct(
        private readonly QueryBus $queryBus,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        /** @var array{sku: string, node_id?: string|null, with_stock?: bool|string|int|null} $filters */
        $filters = $request->validate([
            'sku' => ['required', 'string', 'max:120'],
            'node_id' => ['sometimes', 'nullable', 'uuid'],
            // Por defecto solo ubicaciones con stock (> 0); with_stock=0 incluye las vacías.
            'with_stock' => ['sometimes', 'nullable', 'in:true,false,1,0'],
        ]);

        $withStockOnly = filter_var($filters['with_stock'] ?? true, FILTER_VALIDATE_BOOLEAN);

        /** @var list<SkuLocationView> $views */
        $views = $this->queryBus->ask(new GetLocationsForSku(
            sku: $filters['sku'],
            nodeId: $filters['node_id'] ?? null,
            withStockOnly: $withStockOnly,
            limit: self::FETCH_LIMIT,
            offset: 0,
        ));

        $items = array_map(static fn (SkuLocationView $view): array => $view->toArray(), $views);

        return new JsonResponse(ApiPagination::paginate($items, $request));
    }
}
