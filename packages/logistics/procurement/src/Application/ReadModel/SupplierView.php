<?php

declare(strict_types=1);

namespace Logistics\Procurement\Application\ReadModel;

use Logistics\Procurement\Domain\Model\Supplier;

/**
 * Proyección de lectura de un proveedor para listados y API. Primitivos: no expone objetos de dominio.
 */
final readonly class SupplierView
{
    /**
     * @param array{contact_name: string, email: string, phone: ?string} $contact
     */
    private function __construct(
        public string $id,
        public string $legalName,
        public string $taxId,
        public string $country,
        public string $currency,
        public string $defaultIncoterm,
        public string $status,
        public array $contact,
    ) {}

    public static function fromDomain(Supplier $supplier): self
    {
        return new self(
            $supplier->id()->toString(),
            $supplier->legalName(),
            $supplier->taxId(),
            $supplier->country(),
            $supplier->currency(),
            $supplier->defaultIncoterm(),
            $supplier->status()->value,
            $supplier->contact()->toArray(),
        );
    }

    /**
     * @return array{id: string, legal_name: string, tax_id: string, country: string, currency: string, default_incoterm: string, status: string, contact: array{contact_name: string, email: string, phone: ?string}}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'legal_name' => $this->legalName,
            'tax_id' => $this->taxId,
            'country' => $this->country,
            'currency' => $this->currency,
            'default_incoterm' => $this->defaultIncoterm,
            'status' => $this->status,
            'contact' => $this->contact,
        ];
    }
}
