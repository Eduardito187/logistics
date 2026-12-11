<?php

declare(strict_types=1);

namespace Logistics\Customs\Infrastructure\Persistence\Eloquent\Mapper;

use DateTimeImmutable;
use Logistics\Customs\Domain\Model\BondedEntry;
use Logistics\Customs\Domain\ValueObject\BondedEntryId;
use Logistics\Customs\Domain\ValueObject\BondedEntryStatus;
use Logistics\Customs\Domain\ValueObject\BondedLine;
use Logistics\Customs\Domain\ValueObject\CustomsDocument;
use Logistics\Customs\Domain\ValueObject\CustomsRegime;
use Logistics\Customs\Domain\ValueObject\DuiNumber;
use Logistics\Customs\Domain\ValueObject\ExchangeRate;
use Logistics\Customs\Domain\ValueObject\ImportCharges;
use Logistics\Customs\Infrastructure\Persistence\Eloquent\Model\BondedEntryRecord;

/**
 * Traduce entre el agregado BondedEntry (dominio) y su fila Eloquent (cabecera + líneas/documentos/saldos JSONB).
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

        $exchangeRate = null;
        if ($record->exchange_rate_from !== null && $record->exchange_rate_to !== null && $record->exchange_rate_micros !== null) {
            $exchangeRate = ExchangeRate::of(
                $record->exchange_rate_from,
                $record->exchange_rate_to,
                (int) $record->exchange_rate_micros,
            );
        }

        $duiNumber = $record->dui_number !== null && trim($record->dui_number) !== ''
            ? DuiNumber::of($record->dui_number)
            : null;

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
            ImportCharges::of(
                (int) ($record->freight_cents ?? 0),
                (int) ($record->insurance_cents ?? 0),
                (int) ($record->clearance_cents ?? 0),
                (int) ($record->storage_cents ?? 0),
            ),
            $record->purchase_order_id,
            CustomsRegime::tryFromLoose($record->regime),
            $duiNumber,
            $record->customs_office,
            $exchangeRate,
            $record->country_of_origin,
            $record->foreign_supplier_name,
            $record->idempotency_key,
            $this->intMap($record->nationalized_quantities),
            $this->intMap($record->rejected_quantities),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toRow(BondedEntry $entry): array
    {
        $charges = $entry->charges();
        $exchangeRate = $entry->exchangeRate();

        return [
            'id' => $entry->id()->toString(),
            'reference' => $entry->reference(),
            'bonded_node_id' => $entry->bondedNodeId(),
            'supplier_id' => $entry->supplierId(),
            'purchase_order_number' => $entry->purchaseOrderNumber(),
            'purchase_order_id' => $entry->purchaseOrderId(),
            'currency' => $entry->currency(),
            'incoterm' => $entry->incoterm(),
            'regime' => $entry->regime()?->value,
            'dui_number' => $entry->duiNumber()?->value,
            'customs_office' => $entry->customsOffice(),
            'exchange_rate_from' => $exchangeRate?->fromCurrency,
            'exchange_rate_to' => $exchangeRate?->toCurrency,
            'exchange_rate_micros' => $exchangeRate?->rateMicros,
            'country_of_origin' => $entry->countryOfOrigin(),
            'foreign_supplier_name' => $entry->foreignSupplierName(),
            'idempotency_key' => $entry->idempotencyKey(),
            'freight_cents' => $charges->freightCents,
            'insurance_cents' => $charges->insuranceCents,
            'clearance_cents' => $charges->clearanceCents,
            'storage_cents' => $charges->storageCents,
            'destination_warehouse_id' => $entry->destinationWarehouseId(),
            'deadline' => $entry->deadline()->format('Y-m-d'),
            'status' => $entry->status()->value,
            'lines' => array_map(static fn (BondedLine $line): array => $line->toArray(), $entry->lines()),
            'documents' => array_map(
                static fn (CustomsDocument $document): array => $document->toArray(),
                $entry->documents(),
            ),
            'nationalized_quantities' => $entry->nationalizedQuantities(),
            'rejected_quantities' => $entry->rejectedQuantities(),
        ];
    }

    /**
     * Normaliza un mapa JSONB a `array<string, int>` (SKU → cantidad).
     *
     * @param  array<array-key, mixed> $map
     * @return array<string, int>
     */
    private function intMap(array $map): array
    {
        $result = [];
        foreach ($map as $sku => $quantity) {
            if (is_numeric($quantity)) {
                $result[(string) $sku] = (int) $quantity;
            }
        }

        return $result;
    }
}
