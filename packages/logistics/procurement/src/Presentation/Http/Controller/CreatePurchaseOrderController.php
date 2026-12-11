<?php

declare(strict_types=1);

namespace Logistics\Procurement\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Procurement\Application\Command\CreatePurchaseOrder\CreatePurchaseOrder;
use Logistics\Procurement\Presentation\Http\ApiController;
use Logistics\Procurement\Presentation\Http\Request\CreatePurchaseOrderRequest;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Crea una orden de compra despachando CreatePurchaseOrder al bus CQRS (el id y el número los genera
 * el dominio/repositorio).
 */
final class CreatePurchaseOrderController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(CreatePurchaseOrderRequest $request): JsonResponse
    {
        return $this->guard(function () use ($request): JsonResponse {
            /** @var list<array{sku: string, quantity: int, unit_cost_cents: int}> $lines */
            $lines = $this->normalizeLines($request->array('lines'));

            $this->commands->dispatch(new CreatePurchaseOrder(
                supplierId: $request->string('supplier_id')->toString(),
                currency: $request->string('currency')->toString(),
                incoterm: $request->string('incoterm')->toString(),
                lines: $lines,
                isImport: $request->boolean('is_import'),
            ));

            return $this->accepted(['supplier_id' => $request->string('supplier_id')->toString()]);
        });
    }

    /**
     * @param  array<int|string, mixed>                                      $raw
     * @return list<array{sku: string, quantity: int, unit_cost_cents: int}>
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
                'unit_cost_cents' => (int) ($line['unit_cost_cents'] ?? 0),
            ];
        }

        return $lines;
    }
}
