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
     * @param list<array{sku: string, quantity: int, unit_cost_cents: int, weight_grams?: int|null}> $lines
     * @param list<array{type: string, reference: string, issued_at?: ?string}>                      $documents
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
        // Gastos de cabecera de la importación (centavos) que se prorratean al nacionalizar (landed cost).
        public int $freightCents = 0,
        public int $insuranceCents = 0,
        public int $clearanceCents = 0,
        public int $storageCents = 0,
        // Vínculo explícito a la OC de importación de procurement (I-081) + clave de idempotencia (I-040).
        public ?string $purchaseOrderId = null,
        // Régimen aduanero (I-004) y número de DUI/DIM de primera clase (I-003), opcionales al registrar.
        public ?string $regime = null,
        public ?string $duiNumber = null,
        public ?string $customsOffice = null,
        // Tipo de cambio aplicado USD→moneda nacional (I-011). Los tres juntos o ninguno.
        public ?string $exchangeRateFrom = null,
        public ?string $exchangeRateTo = null,
        public ?int $exchangeRateMicros = null,
        // País de origen y proveedor del exterior (I-022).
        public ?string $countryOfOrigin = null,
        public ?string $foreignSupplierName = null,
        // Clave de idempotencia del registro (I-023): dedupe por re-POST/reentrega sin depender de la OC.
        public ?string $idempotencyKey = null,
    ) {}
}
