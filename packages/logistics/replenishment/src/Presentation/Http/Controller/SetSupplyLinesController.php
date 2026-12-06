<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Replenishment\Application\Command\SetSupplyLines\SetSupplyLines;
use Logistics\Replenishment\Presentation\Http\ApiController;
use Logistics\Replenishment\Presentation\Http\Request\SetSupplyLinesRequest;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Reemplaza las líneas de una orden de abastecimiento (solo en borrador) despachando SetSupplyLines.
 */
final class SetSupplyLinesController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(SetSupplyLinesRequest $request, string $supplyOrderId): JsonResponse
    {
        return $this->guard(function () use ($request, $supplyOrderId): JsonResponse {
            $this->commands->dispatch(new SetSupplyLines(
                supplyOrderId: $supplyOrderId,
                lines: $this->normalizeLines($request->array('lines')),
            ));

            return $this->accepted(['supply_order_id' => $supplyOrderId]);
        });
    }

    /**
     * @param  array<int|string, mixed>                $raw
     * @return list<array{sku: string, quantity: int}>
     */
    private function normalizeLines(array $raw): array
    {
        $lines = [];
        foreach ($raw as $line) {
            if (!is_array($line)) {
                continue;
            }
            $lines[] = [
                'sku' => (string) ($line['sku'] ?? ''),
                'quantity' => (int) ($line['quantity'] ?? 0),
            ];
        }

        return $lines;
    }
}
