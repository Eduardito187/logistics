<?php

declare(strict_types=1);

namespace Logistics\Inventory\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Inventory\Application\Query\GetSkuVelocity\GetSkuVelocity;
use Logistics\Inventory\Application\ReadModel\SkuVelocityView;
use Logistics\Inventory\Presentation\Http\ApiController;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Velocidad de salida por SKU con su clasificación ABC (Pareto) en un rango de fechas. Lectura derivada
 * del ledger de movimientos (sin tabla nueva); rango por defecto: últimos 30 días.
 */
final class GetSkuVelocityController extends ApiController
{
    public function __construct(
        private readonly QueryBus $queries,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        return $this->guard(function () use ($request): JsonResponse {
            $from = $request->string('from')->toString();
            $to = $request->string('to')->toString();
            $warehouseId = $request->string('warehouse_id')->toString();

            /** @var list<SkuVelocityView> $rows */
            $rows = $this->queries->ask(new GetSkuVelocity(
                from: $from !== '' ? $from : null,
                to: $to !== '' ? $to : null,
                warehouseId: $warehouseId !== '' ? $warehouseId : null,
            ));

            return $this->data(array_map(static fn (SkuVelocityView $v): array => $v->toArray(), $rows));
        });
    }
}
