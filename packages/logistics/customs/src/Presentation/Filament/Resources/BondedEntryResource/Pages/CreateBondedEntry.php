<?php

declare(strict_types=1);

namespace Logistics\Customs\Presentation\Filament\Resources\BondedEntryResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Logistics\Customs\Application\Command\RegisterBondedEntry\RegisterBondedEntry;
use Logistics\Customs\Infrastructure\Persistence\Eloquent\Model\BondedEntryRecord;
use Logistics\Customs\Presentation\Filament\Resources\BondedEntryResource;
use Logistics\Shared\Application\Command\CommandBus;

/**
 * Alta de una entrada en depósito transitorio desde el admin.
 *
 * No persiste con Eloquent: despacha RegisterBondedEntry al bus CQRS (el dominio genera id y referencia).
 * La referencia es correlativa creciente, así que la fila recién creada es la de mayor referencia.
 */
final class CreateBondedEntry extends CreateRecord
{
    protected static string $resource = BondedEntryResource::class;

    /**
     * @param array<string, mixed> $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $lines = [];
        foreach (is_array($data['lines'] ?? null) ? $data['lines'] : [] as $line) {
            if (!is_array($line)) {
                continue;
            }
            $lines[] = [
                'sku' => (string) ($line['sku'] ?? ''),
                'quantity' => (int) ($line['quantity'] ?? 0),
                'unit_cost_cents' => (int) ($line['unit_cost_cents'] ?? 0),
            ];
        }

        $documents = [];
        foreach (is_array($data['documents'] ?? null) ? $data['documents'] : [] as $document) {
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

        $purchaseOrderNumber = $data['purchase_order_number'] ?? null;
        $incoterm = $data['incoterm'] ?? null;
        $supplierId = $data['supplier_id'] ?? null;

        app(CommandBus::class)->dispatch(new RegisterBondedEntry(
            bondedNodeId: (string) $data['bonded_node_id'],
            destinationWarehouseId: (string) $data['destination_warehouse_id'],
            currency: (string) $data['currency'],
            deadline: (string) $data['deadline'],
            lines: $lines,
            supplierId: is_string($supplierId) && $supplierId !== '' ? $supplierId : null,
            purchaseOrderNumber: is_string($purchaseOrderNumber) && $purchaseOrderNumber !== '' ? $purchaseOrderNumber : null,
            incoterm: is_string($incoterm) && $incoterm !== '' ? $incoterm : null,
            documents: $documents,
        ));

        // La referencia es monotónica: la entrada recién creada es la de mayor referencia.
        return BondedEntryRecord::query()->orderByDesc('reference')->firstOrFail();
    }
}
