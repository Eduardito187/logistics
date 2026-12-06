<?php

declare(strict_types=1);

namespace Logistics\Replenishment\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Replenishment\Application\Command\CreateSupplyOrder\CreateSupplyOrder;
use Logistics\Replenishment\Presentation\Http\ApiController;
use Logistics\Replenishment\Presentation\Http\Request\CreateSupplyOrderRequest;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Crea una orden de abastecimiento despachando CreateSupplyOrder al bus CQRS (el id y la referencia los
 * genera el dominio/repositorio).
 */
final class CreateSupplyOrderController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(CreateSupplyOrderRequest $request): JsonResponse
    {
        return $this->guard(function () use ($request): JsonResponse {
            $this->commands->dispatch(new CreateSupplyOrder(
                originNodeId: $request->string('origin_node_id')->toString(),
                destinationNodeId: $request->string('destination_node_id')->toString(),
                lines: $this->normalizeLines($request->array('lines')),
            ));

            return $this->accepted(['origin_node_id' => $request->string('origin_node_id')->toString()]);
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
