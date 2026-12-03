<?php

declare(strict_types=1);

namespace Logistics\Customs\Application\Command\RegisterBondedEntry;

use Logistics\Shared\Application\Command\Command;

/**
 * Intención de registrar una entrada en depósito transitorio aduanero (nace en depósito).
 */
final readonly class RegisterBondedEntry implements Command
{
    /**
     * @param list<array{sku: string, quantity: int, unit_cost_cents: int}>              $lines
     * @param list<array{type: string, reference: string, issued_at?: ?string}>          $documents
     */
    public function __construct(
        public string $bondedNodeId,
        public string $destinationWarehouseId,
        public string $currency,
        public string $deadline,
        public array $lines,
        public ?string $supplierId = null,
        public ?string $purchaseOrderNumber = null,
        public ?string $incoterm = null,
        public array $documents = [],
    ) {}
}
