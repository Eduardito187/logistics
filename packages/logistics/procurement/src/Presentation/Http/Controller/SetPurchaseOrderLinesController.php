<?php

declare(strict_types=1);

namespace Logistics\Procurement\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Procurement\Application\Command\SetPurchaseOrderLines\SetPurchaseOrderLines;
use Logistics\Procurement\Presentation\Http\ApiController;
use Logistics\Procurement\Presentation\Http\Request\SetPurchaseOrderLinesRequest;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Reemplaza las líneas de una orden de compra en borrador despachando SetPurchaseOrderLines al bus.
 */
final class SetPurchaseOrderLinesController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(SetPurchaseOrderLinesRequest $request, string $purchaseOrderId): JsonResponse
    {
        return $this->guard(function () use ($request, $purchaseOrderId): JsonResponse {
            $lines = [];
            foreach ($request->array('lines') as $line) {
                if (!is_array($line)) {
                    continue;
                }
                $lines[] = [
                    'sku' => (string) ($line['sku'] ?? ''),
                    'quantity' => (int) ($line['quantity'] ?? 0),
                    'unit_cost_cents' => (int) ($line['unit_cost_cents'] ?? 0),
                ];
            }

            $this->commands->dispatch(new SetPurchaseOrderLines(
                purchaseOrderId: $purchaseOrderId,
                lines: $lines,
            ));

            return $this->accepted(['purchase_order_id' => $purchaseOrderId]);
        });
    }
}
