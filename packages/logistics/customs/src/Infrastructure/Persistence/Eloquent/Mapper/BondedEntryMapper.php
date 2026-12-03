<?php

declare(strict_types=1);

namespace Logistics\Customs\Infrastructure\Persistence\Eloquent\Mapper;

use DateTimeImmutable;
use Logistics\Customs\Domain\Model\BondedEntry;
use Logistics\Customs\Domain\ValueObject\BondedEntryId;
use Logistics\Customs\Domain\ValueObject\BondedEntryStatus;
use Logistics\Customs\Domain\ValueObject\BondedLine;
use Logistics\Customs\Domain\ValueObject\CustomsDocument;
use Logistics\Customs\Infrastructure\Persistence\Eloquent\Model\BondedEntryRecord;

/**
 * Traduce entre el agregado BondedEntry (dominio) y su fila Eloquent (cabecera + líneas/documentos JSONB).
 */
final class BondedEntryMapper
{
    public function toDomain(BondedEntryRecord $record): BondedEntry
    {
        $lines = [];
        foreach ($record->lines as $line) {
            if (is_array($line)) {
                /** @var array{sku: string, quantity: int, unit_cost_cents: int} $line */
                $lines[] = BondedLine::fromArray($line);
            }
        }

        $documents = [];
        foreach ($record->documents as $document) {
            if (is_array($document)) {
                /** @var array{type: string, reference: string, issued_at?: ?string} $document */
                $documents[] = CustomsDocument::fromArray($document);
            }
        }

        return BondedEntry::reconstitute(
            BondedEntryId::fromString($record->id),
            $record->reference,
            $record->bonded_node_id,
            $record->destination_warehouse_id,
            $record->currency,
            $record->incoterm,
            $record->supplier_id,
            $record->purchase_order_number,
            new DateTimeImmutable($record->deadline->format('Y-m-d')),
            BondedEntryStatus::fromLoose($record->status),
            $lines,
            $documents,
        );
    }

    /**
     * @return array{id: string, reference: string, bonded_node_id: string, supplier_id: ?string, purchase_order_number: ?string, currency: string, incoterm: ?string, destination_warehouse_id: string, deadline: string, status: string, lines: list<array{sku: string, quantity: int, unit_cost_cents: int}>, documents: list<array{type: string, reference: string, issued_at: ?string}>}
     */
    public function toRow(BondedEntry $entry): array
    {
        return [
            'id' => $entry->id()->toString(),
            'reference' => $entry->reference(),
            'bonded_node_id' => $entry->bondedNodeId(),
            'supplier_id' => $entry->supplierId(),
            'purchase_order_number' => $entry->purchaseOrderNumber(),
            'currency' => $entry->currency(),
            'incoterm' => $entry->incoterm(),
            'destination_warehouse_id' => $entry->destinationWarehouseId(),
            'deadline' => $entry->deadline()->format('Y-m-d'),
            'status' => $entry->status()->value,
            'lines' => array_map(static fn (BondedLine $line): array => $line->toArray(), $entry->lines()),
            'documents' => array_map(
                static fn (CustomsDocument $document): array => $document->toArray(),
                $entry->documents(),
            ),
        ];
    }
}
