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
 * venció) y `overdue` (bool), derivados a la fecha de referencia.
 *
 * La referencia humana (`BOND-000123`) es lo que se muestra; el UUID (`id`) es técnico y no se expone.
 */
final readonly class BondedEntryView
{
    /**
     * @param list<array{sku: string, quantity: int, unit_cost_cents: int}>    $lines
     * @param list<array{type: string, reference: string, issued_at: ?string}> $documents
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
        public string $deadline,
        public string $status,
        public int $daysToDeadline,
        public bool $overdue,
        public array $lines,
        public array $documents,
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
            $entry->deadline()->format('Y-m-d'),
            $entry->status()->value,
            $entry->daysToDeadlineFrom($reference),
            $entry->isOverdueAt($reference),
            array_map(static fn (BondedLine $line): array => $line->toArray(), $entry->lines()),
            array_map(static fn (CustomsDocument $document): array => $document->toArray(), $entry->documents()),
        );
    }

    /**
     * @return array{id: string, reference: string, bonded_node_id: string, destination_warehouse_id: string, currency: string, incoterm: ?string, supplier_id: ?string, purchase_order_number: ?string, deadline: string, status: string, days_to_deadline: int, overdue: bool, lines: list<array{sku: string, quantity: int, unit_cost_cents: int}>, documents: list<array{type: string, reference: string, issued_at: ?string}>}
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
            'deadline' => $this->deadline,
            'status' => $this->status,
            'days_to_deadline' => $this->daysToDeadline,
            'overdue' => $this->overdue,
            'lines' => $this->lines,
            'documents' => $this->documents,
        ];
    }
}
