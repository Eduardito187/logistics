<?php

declare(strict_types=1);

namespace Logistics\Customs\Domain\Event;

use Logistics\Shared\Domain\Event\BaseDomainEvent;

/**
 * Se registró una entrada en depósito transitorio aduanero (nace en depósito, `in_bond`).
 */
final readonly class BondedEntryRegistered extends BaseDomainEvent
{
    /**
     * @param list<array{sku: string, quantity: int, unit_cost_cents: int}>    $lines
     * @param list<array{type: string, reference: string, issued_at: ?string}> $documents
     */
    public function __construct(
        string $aggregateId,
        public string $reference,
        public string $bondedNodeId,
        public string $destinationWarehouseId,
        public string $currency,
        public string $deadline,
        public array $lines,
        public ?string $supplierId,
        public ?string $purchaseOrderNumber,
        public ?string $incoterm,
        public array $documents,
        public ?string $regime = null,
        public ?string $duiNumber = null,
    ) {
        parent::__construct($aggregateId);
    }

    public function eventName(): string
    {
        return 'customs.bonded_entry_registered';
    }

    public function payload(): array
    {
        return [
            'reference' => $this->reference,
            'bonded_node_id' => $this->bondedNodeId,
            'destination_warehouse_id' => $this->destinationWarehouseId,
            'currency' => $this->currency,
            'deadline' => $this->deadline,
            'supplier_id' => $this->supplierId,
            'purchase_order_number' => $this->purchaseOrderNumber,
            'incoterm' => $this->incoterm,
            'regime' => $this->regime,
            'dui_number' => $this->duiNumber,
            'lines' => $this->lines,
            'documents' => $this->documents,
        ];
    }
}
