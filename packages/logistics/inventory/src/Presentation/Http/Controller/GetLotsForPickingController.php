<?php

declare(strict_types=1);

namespace Logistics\Inventory\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Logistics\Inventory\Application\Query\GetLotsForPicking\GetLotsForPicking;
use Logistics\Inventory\Application\ReadModel\LotView;
use Logistics\Inventory\Presentation\Http\ApiController;
use Logistics\Shared\Application\Query\QueryBus;

/**
 * Lotes de un almacén/sku con disponible > 0, ordenados para picking (FEFO por defecto, FIFO opcional).
 * Deja listo el orden de consumo para que el pick real tome el lote correcto (vence primero = sale primero).
 */
final class GetLotsForPickingController extends ApiController
{
    public function __construct(
        private readonly QueryBus $queries,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        return $this->guard(function () use ($request): JsonResponse {
            $strategy = $request->string('strategy')->toString();
            $ownerPartyId = $request->string('owner_party_id')->toString();

            /** @var list<LotView> $rows */
            $rows = $this->queries->ask(new GetLotsForPicking(
                warehouseId: $request->string('warehouse_id')->toString(),
                sku: $request->string('sku')->toString(),
                strategy: $strategy !== '' ? $strategy : 'fefo',
                ownerPartyId: $ownerPartyId !== '' ? $ownerPartyId : null,
            ));

            return $this->data(array_map(static fn (LotView $v): array => $v->toArray(), $rows));
        });
    }
}
