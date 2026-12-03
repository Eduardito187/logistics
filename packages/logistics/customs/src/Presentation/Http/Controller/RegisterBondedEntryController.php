<?php

declare(strict_types=1);

namespace Logistics\Customs\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Logistics\Customs\Application\Command\RegisterBondedEntry\RegisterBondedEntry;
use Logistics\Customs\Presentation\Http\ApiController;
use Logistics\Customs\Presentation\Http\Request\RegisterBondedEntryRequest;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Registra una entrada en depósito transitorio despachando RegisterBondedEntry al bus CQRS (el id y la
 * referencia los genera el dominio/repositorio).
 */
final class RegisterBondedEntryController extends ApiController
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    public function __invoke(RegisterBondedEntryRequest $request): JsonResponse
    {
        return $this->guard(function () use ($request): JsonResponse {
            $supplierId = $request->input('supplier_id');
            $purchaseOrderNumber = $request->input('purchase_order_number');
            $incoterm = $request->input('incoterm');

            $this->commands->dispatch(new RegisterBondedEntry(
                bondedNodeId: $request->string('bonded_node_id')->toString(),
                destinationWarehouseId: $request->string('destination_warehouse_id')->toString(),
                currency: $request->string('currency')->toString(),
                deadline: $request->string('deadline')->toString(),
                lines: $this->normalizeLines($request->array('lines')),
                supplierId: is_string($supplierId) && $supplierId !== '' ? $supplierId : null,
                purchaseOrderNumber: is_string($purchaseOrderNumber) && $purchaseOrderNumber !== '' ? $purchaseOrderNumber : null,
                incoterm: is_string($incoterm) && $incoterm !== '' ? $incoterm : null,
                documents: $this->normalizeDocuments($request->array('documents')),
            ));

            return $this->accepted(['bonded_node_id' => $request->string('bonded_node_id')->toString()]);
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

    /**
     * @param  array<int|string, mixed>                                         $raw
     * @return list<array{type: string, reference: string, issued_at: ?string}>
     */
    private function normalizeDocuments(array $raw): array
    {
        $documents = [];
        foreach ($raw as $document) {
            if (!is_array($document)) {
                continue;
            }
            $issuedAt = $document['issued_at'] ?? null;
            $documents[] = [
                'type' => (string) ($document['type'] ?? ''),
                'reference' => (string) ($document['reference'] ?? ''),
                'issued_at' => is_string($issuedAt) && $issuedAt !== '' ? $issuedAt : null,
            ];
        }

        return $documents;
    }
}
