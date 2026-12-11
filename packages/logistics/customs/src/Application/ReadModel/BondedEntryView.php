<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\ReadModel;

use DateTimeImmutable;
use Logistics\Customs\Domain\Model\BondedEntry;
use Logistics\Customs\Domain\ValueObject\BondedLine;
use Logistics\Customs\Domain\ValueObject\CustomsDocument;

/**
 * Proyección de lectura de una entrada en depósito transitorio para listados y API. Primitivos: no
 * expone objetos de dominio. Agrega `days_to_deadline` (días con signo hasta el plazo, negativo si ya
 * venció) y `overdue` (bool), derivados a la fecha de referencia, el régimen/DUI/tipo de cambio/valoración
 * (Ola 2) y los saldos nacionalizado/rechazado/pendiente por SKU (nacionalización parcial).
 *
 * La referencia humana (`BOND-000123`) es lo que se muestra; el UUID (`id`) es técnico y no se expone.
 */
final readonly class BondedEntryView
{
    /**
     * @param list<array{sku: string, quantity: int, unit_cost_cents: int, weight_grams: int|null}>             $lines
     * @param list<array{type: string, reference: string, issued_at: ?string}>                                  $documents
     * @param array{currency: string, fob_cents: int, freight_cents: int, insurance_cents: int, cif_cents: int} $valuation
     * @param array{from_currency: string, to_currency: string, rate_micros: int}|null                          $exchangeRate
     * @param list<string>                                                                                      $duiReferences
     * @param array<string, int>                                                                                $nationalizedQuantities
     * @param array<string, int>                                                                                $rejectedQuantities
     * @param array<string, int>                                                                                $remainingQuantities
     */
    private function __construct(
        public string $id,
        public string $reference,
        public string $bondedNodeId,
        public string $destinationWarehouseId,
        public string $currency,
        public ?string $incoterm,
        public ?string $supplierId,
        public ?string $purchaseOrderNumber,
        public ?string $regime,
        public ?string $duiNumber,
        public ?string $customsOffice,
        public ?string $countryOfOrigin,
        public ?string $foreignSupplierName,
        public string $deadline,
        public string $status,
        public int $daysToDeadline,
        public bool $overdue,
        public array $lines,
        public array $documents,
        public array $valuation,
        public ?array $exchangeRate,
        public array $duiReferences,
        public array $nationalizedQuantities,
        public array $rejectedQuantities,
        public array $remainingQuantities,
    ) {}

    public static function fromDomain(BondedEntry $entry, ?DateTimeImmutable $reference = null): self
    {
        $reference ??= new DateTimeImmutable;

        return new self(
            $entry->id()->toString(),
            $entry->reference(),
            $entry->bondedNodeId(),
            $entry->destinationWarehouseId(),
            $entry->currency(),
            $entry->incoterm(),
            $entry->supplierId(),
            $entry->purchaseOrderNumber(),
            $entry->regime()?->value,
            $entry->duiNumber()?->value,
            $entry->customsOffice(),
            $entry->countryOfOrigin(),
            $entry->foreignSupplierName(),
            $entry->deadline()->format('Y-m-d'),
            $entry->status()->value,
            $entry->daysToDeadlineFrom($reference),
            $entry->isOverdueAt($reference),
            array_map(static fn (BondedLine $line): array => $line->toArray(), $entry->lines()),
            array_map(static fn (CustomsDocument $document): array => $document->toArray(), $entry->documents()),
            $entry->customsValuation()->toArray(),
            $entry->exchangeRate()?->toArray(),
            $entry->duiReferences(),
            $entry->nationalizedQuantities(),
            $entry->rejectedQuantities(),
            $entry->remainingQuantities(),
        );
    }

    /**
     * @return array{id: string, reference: string, bonded_node_id: string, destination_warehouse_id: string, currency: string, incoterm: ?string, supplier_id: ?string, purchase_order_number: ?string, regime: ?string, dui_number: ?string, customs_office: ?string, country_of_origin: ?string, foreign_supplier_name: ?string, deadline: string, status: string, days_to_deadline: int, overdue: bool, lines: list<array{sku: string, quantity: int, unit_cost_cents: int, weight_grams: int|null}>, documents: list<array{type: string, reference: string, issued_at: ?string}>, valuation: array{currency: string, fob_cents: int, freight_cents: int, insurance_cents: int, cif_cents: int}, exchange_rate: array{from_currency: string, to_currency: string, rate_micros: int}|null, dui_references: list<string>, nationalized_quantities: array<string, int>, rejected_quantities: array<string, int>, remaining_quantities: array<string, int>}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'bonded_node_id' => $this->bondedNodeId,
            'destination_warehouse_id' => $this->destinationWarehouseId,
            'currency' => $this->currency,
            'incoterm' => $this->incoterm,
            'supplier_id' => $this->supplierId,
            'purchase_order_number' => $this->purchaseOrderNumber,
            'regime' => $this->regime,
            'dui_number' => $this->duiNumber,
            'customs_office' => $this->customsOffice,
            'country_of_origin' => $this->countryOfOrigin,
            'foreign_supplier_name' => $this->foreignSupplierName,
            'deadline' => $this->deadline,
            'status' => $this->status,
            'days_to_deadline' => $this->daysToDeadline,
            'overdue' => $this->overdue,
            'lines' => $this->lines,
            'documents' => $this->documents,
            'valuation' => $this->valuation,
            'exchange_rate' => $this->exchangeRate,
            'dui_references' => $this->duiReferences,
            'nationalized_quantities' => $this->nationalizedQuantities,
            'rejected_quantities' => $this->rejectedQuantities,
            'remaining_quantities' => $this->remainingQuantities,
        ];
    }
}
