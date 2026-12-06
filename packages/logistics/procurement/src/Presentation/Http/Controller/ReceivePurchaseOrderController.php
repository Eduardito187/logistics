<?php

declare(strict_types=1);

namespace Logistics\Procurement\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Procurement\Application\Command\ReceivePurchaseOrder\ReceivePurchaseOrder;
use Logistics\Procurement\Presentation\Http\ApiController;
use Logistics\Procurement\Presentation\Http\Request\ReceivePurchaseOrderRequest;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Registra una recepción contra una orden de compra despachando ReceivePurchaseOrder al bus CQRS.
 */
final class ReceivePurchaseOrderController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(ReceivePurchaseOrderRequest $request, string $purchaseOrderId): JsonResponse
    {
        return $this->guard(function () use ($request, $purchaseOrderId): JsonResponse {
            $lines = [];
            foreach ($request->array('lines') as $line) {
                if (!is_array($line)) {
                    continue;
                }
                $expiresAt = $line['expires_at'] ?? null;
                $lines[] = [
                    'sku' => (string) ($line['sku'] ?? ''),
                    'accepted' => (int) ($line['accepted'] ?? 0),
                    'expiresAt' => is_string($expiresAt) && $expiresAt !== '' ? $expiresAt : null,
                ];
            }

            $this->commands->dispatch(new ReceivePurchaseOrder(
                purchaseOrderId: $purchaseOrderId,
                warehouseId: $request->string('warehouse_id')->toString(),
                lines: $lines,
            ));

            return $this->accepted(['purchase_order_id' => $purchaseOrderId]);
        });
    }
}
